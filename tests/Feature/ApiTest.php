<?php

namespace Tests\Feature;

use App\Enums\QuestionType;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\PollService;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsPolls;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use BuildsPolls;
    use RefreshDatabase;

    private function token(): string
    {
        $plain = Str::random(40);
        ApiToken::create(['name' => 'test', 'token_hash' => hash('sha256', $plain)]);

        return $plain;
    }

    public function test_requests_without_valid_token_get_401(): void
    {
        $poll = $this->makePoll();
        $url = "/api/polls/{$poll->id}/stats";

        $this->getJson($url)->assertUnauthorized();
        $this->withToken('wrong-token')->getJson($url)->assertUnauthorized();

        $plain = $this->token();
        ApiToken::query()->update(['revoked_at' => now()]);
        $this->withToken($plain)->getJson($url)->assertUnauthorized();
    }

    public function test_missing_or_deleted_poll_gets_404(): void
    {
        $plain = $this->token();
        $poll = $this->makePoll();

        $this->withToken($plain)->getJson('/api/polls/999999/stats')->assertNotFound();
        $this->withToken($plain)->getJson('/api/polls/abc/stats')->assertNotFound();

        app(PollService::class)->delete($poll);
        $this->withToken($plain)->getJson("/api/polls/{$poll->id}/stats")->assertNotFound();
    }

    public function test_response_structure_and_value_types_match_the_specification(): void
    {
        $poll = $this->makePoll([
            $this->qd(QuestionType::Single, 'Любимый цвет?', ['Красный', 'Синий', 'Зелёный']),
            $this->qd(QuestionType::Scale, 'Оцените курс', [], ['scale_max' => 5]),
        ]);
        $this->addResponse($poll, [1 => 0, 2 => 5]);
        $this->addResponse($poll, [1 => 1, 2 => 3]);
        $this->addResponse($poll, [1 => 2, 2 => 4]);
        $this->addResponse($poll, [1 => 0, 2 => 1], ['is_excluded' => true]);   // не должно попасть в API

        $json = $this->withToken($this->token())->getJson("/api/polls/{$poll->id}/stats")
            ->assertOk()
            ->assertJsonStructure([
                'poll' => ['id', 'title', 'status', 'responses_count'],
                'questions' => [
                    '*' => ['id', 'type', 'text', 'answered'],
                ],
            ])
            ->json();

        $this->assertIsInt($json['poll']['id']);
        $this->assertSame('published', $json['poll']['status']);
        $this->assertSame(3, $json['poll']['responses_count']);
        $this->assertCount(2, $json['questions']);

        [$single, $scale] = $json['questions'];

        $this->assertIsInt($single['id']);
        $this->assertSame('single', $single['type']);
        $this->assertIsString($single['text']);
        $this->assertSame(3, $single['answered']);
        $this->assertSame(['id', 'text', 'count', 'percent'], array_keys($single['options'][0]));
        $this->assertSame([34, 33, 33], array_column($single['options'], 'percent'));
        $this->assertIsInt($single['options'][0]['count']);

        $this->assertSame('scale', $scale['type']);
        $this->assertSame(3, $scale['answered']);
        $this->assertEquals(4.0, $scale['average']);
        $this->assertSame(4, $scale['median']);
        $this->assertSame([1 => 0, 2 => 0, 3 => 1, 4 => 1, 5 => 1], $scale['distribution']);
        $this->assertArrayNotHasKey('options', $scale);
    }

    public function test_limit_is_sixty_requests_per_minute_per_token(): void
    {
        $poll = $this->makePoll();
        $url = "/api/polls/{$poll->id}/stats";
        $first = $this->token();
        $second = $this->token();

        foreach (range(1, 60) as $i) {
            $this->withToken($first)->getJson($url)->assertOk();
        }

        $this->withToken($first)->getJson($url)->assertStatus(429)->assertHeader('Retry-After');
        $this->withToken($second)->getJson($url)->assertOk();   // лимит — на токен
    }

    public function test_admin_creates_token_shown_once_and_stored_only_as_hash(): void
    {
        $this->seed(UserSeeder::class);
        $admin = User::where('login', 'admin')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.api-tokens.store'), ['name' => 'Отчёты'])
            ->assertRedirect(route('admin.api-tokens.index'));

        $plain = session('new_token');
        $stored = ApiToken::firstOrFail();

        $this->assertSame(40, strlen($plain));
        $this->assertSame(hash('sha256', $plain), $stored->token_hash);
        $this->assertDatabaseMissing('api_tokens', ['token_hash' => $plain]);

        $this->get(route('admin.api-tokens.index'))->assertOk()->assertSee($plain);       // один раз
        $this->get(route('admin.api-tokens.index'))->assertOk()->assertDontSee($plain);

        // токен работает, после отзыва — 401
        $poll = $this->makePoll();
        $this->withToken($plain)->getJson("/api/polls/{$poll->id}/stats")->assertOk();

        $this->post(route('admin.api-tokens.revoke', $stored))->assertSessionHas('success', 'Токен отозван.');
        $this->withToken($plain)->getJson("/api/polls/{$poll->id}/stats")->assertUnauthorized();
    }

    public function test_analyst_cannot_open_or_manage_api_tokens(): void
    {
        $this->seed(UserSeeder::class);
        $analyst = User::where('login', 'analyst')->firstOrFail();
        $token = ApiToken::create(['name' => 'x', 'token_hash' => hash('sha256', 'x')]);

        $this->actingAs($analyst);
        $this->get(route('admin.api-tokens.index'))->assertForbidden();
        $this->post(route('admin.api-tokens.store'), ['name' => 'Новый'])->assertForbidden();
        $this->post(route('admin.api-tokens.revoke', $token))->assertForbidden();

        $this->assertNull($token->fresh()->revoked_at);
        $this->assertSame(1, ApiToken::count());
    }
}