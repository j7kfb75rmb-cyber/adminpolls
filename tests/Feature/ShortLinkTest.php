<?php

namespace Tests\Feature;

use App\Enums\PollStatus;
use App\Enums\QuestionType;
use App\Exceptions\CodeGenerationException;
use App\Models\Category;
use App\Models\Poll;
use App\Models\Response;
use App\Models\ShortLink;
use App\Models\User;
use App\Services\PollService;
use App\Services\ShortLinkService;
use Database\Seeders\UserSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShortLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $analyst;
    private Poll $poll;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UserSeeder::class);
        $this->admin = User::where('login', 'admin')->firstOrFail();
        $this->analyst = User::where('login', 'analyst')->firstOrFail();

        $this->poll = app(PollService::class)->create([
            'title' => 'Опрос', 'description' => 'Описание',
            'category_id' => Category::create(['title' => 'Образование'])->id,
            'starts_at' => null, 'ends_at' => null,
            'questions' => [[
                'id' => null, 'type' => QuestionType::Text, 'text' => 'Ваш комментарий', 'is_required' => true,
                'min_choices' => null, 'max_choices' => null, 'scale_max' => null, 'options' => [],
            ]],
        ]);
    }

    private function forceLink(array $attributes = []): ShortLink
    {
        static $n = 0;
        $n++;

        return ShortLink::forceCreate($attributes + [
            'poll_id' => $this->poll->id, 'code' => 'CODE'.str_pad((string) $n, 3, '2', STR_PAD_LEFT),
            'name' => "Ссылка $n", 'is_active' => true,
        ]);
    }

    public function test_admin_creates_link_with_code_of_variant_alphabet_and_gets_notification(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.polls.links.store', $this->poll), ['name' => 'Рассылка в Telegram'])
            ->assertRedirect(route('admin.polls.links.index', $this->poll));

        $link = ShortLink::firstOrFail();

        // 7 символов, без 0, O, o, 1, l, I
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Za-km-np-z2-9]{7}$/', $link->code);
        $this->assertTrue($link->is_active);
        $this->assertSame(0, (int) $link->fresh()->views_count);

        $this->actingAs($this->admin)
            ->post(route('admin.polls.links.store', $this->poll), ['name' => 'Ещё одна'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, ShortLink::latest('id')->first()->url()));
    }

    public function test_link_validation_rules(): void
    {
        $this->actingAs($this->admin);
        $url = route('admin.polls.links.store', $this->poll);

        $this->post($url, ['name' => ''])->assertSessionHasErrors('name');
        $this->post($url, ['name' => str_repeat('я', 65)])->assertSessionHasErrors('name');
        $this->post($url, ['name' => 'Ок', 'max_completions' => 0])->assertSessionHasErrors('max_completions');
        $this->post($url, ['name' => 'Ок', 'max_completions' => 'abc'])->assertSessionHasErrors('max_completions');
        $this->post($url, ['name' => 'Ок', 'expires_at' => now()->subDay()->format('Y-m-d H:i')])
            ->assertSessionHasErrors('expires_at');

        $this->assertSame(0, ShortLink::count());

        $this->post($url, [
            'name' => 'Ок', 'max_completions' => 5,
            'expires_at' => now()->addDays(2)->format('Y-m-d H:i'),
        ])->assertSessionDoesntHaveErrors();
        $this->assertSame(5, ShortLink::firstOrFail()->max_completions);
    }

    public function test_link_password_is_stored_only_as_hash(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.polls.links.store', $this->poll), ['name' => 'Закрытая', 'password' => 'secret12']);

        $link = ShortLink::firstOrFail();
        $this->assertNotNull($link->password_hash);
        $this->assertNotSame('secret12', $link->password_hash);
    }

    public function test_analyst_can_view_links_but_gets_403_on_changes(): void
    {
        $link = $this->forceLink();
        $this->actingAs($this->analyst);

        $this->get(route('admin.polls.links.index', $this->poll))->assertOk()->assertSee($link->code);
        $this->post(route('admin.polls.links.store', $this->poll), ['name' => 'Новая'])->assertForbidden();
        $this->post(route('admin.links.toggle', $link))->assertForbidden();
        $this->delete(route('admin.links.destroy', $link))->assertForbidden();

        $this->assertTrue($link->fresh()->is_active);
        $this->assertNotSoftDeleted('short_links', ['id' => $link->id]);
    }

    public function test_list_shows_counters_conversion_remaining_and_statuses(): void
    {
        $this->forceLink(['name' => 'Рабочая', 'views_count' => 8, 'completions_count' => 2, 'max_completions' => 10]);
        $this->forceLink(['name' => 'Выключенная', 'is_active' => false]);
        $this->forceLink(['name' => 'Старая', 'expires_at' => now()->subDay()]);
        $this->forceLink(['name' => 'Полная', 'views_count' => 3, 'completions_count' => 3, 'max_completions' => 3]);

        $this->actingAs($this->admin)->get(route('admin.polls.links.index', $this->poll))
            ->assertOk()
            ->assertSee('25.0%')          // 2 из 8
            ->assertSee('100.0%')
            ->assertSee('—')              // 0 переходов
            ->assertSee('активна')
            ->assertSee('неактивна')
            ->assertSee('истёк срок')
            ->assertSee('лимит исчерпан');
    }

    public function test_link_can_be_deactivated_and_activated(): void
    {
        $link = $this->forceLink();
        $this->actingAs($this->admin);

        $this->post(route('admin.links.toggle', $link))->assertRedirect();
        $this->assertFalse($link->fresh()->is_active);

        $this->post(route('admin.links.toggle', $link))->assertRedirect();
        $this->assertTrue($link->fresh()->is_active);
    }

    public function test_deleting_link_keeps_responses_and_its_code_stays_reserved(): void
    {
        $link = $this->forceLink(['code' => 'TAKEN22']);
        $response = Response::create([
            'poll_id' => $this->poll->id, 'short_link_id' => $link->id, 'ip' => '127.0.0.1',
            'form_issued_at' => now(), 'submitted_at' => now(), 'duration_seconds' => 30,
        ]);

        $this->actingAs($this->admin)->delete(route('admin.links.destroy', $link))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('short_links', ['id' => $link->id]);
        $this->assertSame($link->id, $response->fresh()->short_link_id);
        $this->assertTrue($response->fresh()->shortLink->trashed());

        // код удалённой ссылки повторно не выдаётся: уникальный индекс в БД
        $this->expectException(QueryException::class);
        $this->forceLink(['code' => 'TAKEN22']);
    }

    public function test_code_generation_retries_on_collision_and_gives_up_after_five_attempts(): void
    {
        $this->forceLink(['code' => 'TAKEN22'])->delete();   // даже удалённый код занят

        $service = new class extends ShortLinkService {
            public array $codes = [];

            public function randomCode(): string
            {
                return array_shift($this->codes);
            }
        };

        $service->codes = ['TAKEN22', 'TAKEN22', 'FRESH44'];
        $link = $service->create(['poll_id' => $this->poll->id, 'name' => 'После коллизий']);
        $this->assertSame('FRESH44', $link->code);

        $service->codes = array_fill(0, 5, 'TAKEN22');
        $this->expectException(CodeGenerationException::class);
        $service->create(['poll_id' => $this->poll->id, 'name' => 'Не получится']);
    }
}