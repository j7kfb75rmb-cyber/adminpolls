<?php

namespace Tests\Feature;

use App\Enums\QuestionType;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\User;
use App\Services\PollService;
use App\Services\ShortLinkService;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsPolls;
use Tests\TestCase;

class AuditTest extends TestCase
{
    use BuildsPolls;
    use RefreshDatabase;

    private User $admin;
    private User $analyst;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UserSeeder::class);
        $this->admin = User::where('login', 'admin')->firstOrFail();
        $this->analyst = User::where('login', 'analyst')->firstOrFail();
    }

    public function test_changes_are_logged_with_user_ip_entity_and_only_changed_fields(): void
    {
        $this->actingAs($this->admin)->post(route('admin.categories.store'), ['title' => 'Спорт']);
        $category = Category::firstOrFail();

        $created = AuditLog::where('action', 'created')->where('entity_type', 'category')->firstOrFail();
        $this->assertSame($this->admin->id, $created->user_id);
        $this->assertSame('admin', $created->user_login);
        $this->assertSame('127.0.0.1', $created->ip);
        $this->assertSame($category->id, $created->entity_id);
        $this->assertSame('Спорт', $created->new_values['title']);
        $this->assertNull($created->old_values);

        $this->put(route('admin.categories.update', $category), ['title' => 'Здоровье']);

        $updated = AuditLog::where('action', 'updated')->firstOrFail();
        $this->assertEqualsCanonicalizing(['title', 'title_normalized'], array_keys($updated->new_values));
        $this->assertSame('Спорт', $updated->old_values['title']);
        $this->assertSame('Здоровье', $updated->new_values['title']);
        $this->assertArrayNotHasKey('updated_at', $updated->new_values);

        $this->delete(route('admin.categories.destroy', $category));
        $this->assertSame(1, AuditLog::where('action', 'deleted')->where('entity_type', 'category')->count());
    }

    public function test_poll_status_change_logs_only_the_status_field(): void
    {
        $poll = $this->makePoll(null, [], \App\Enums\PollStatus::Draft);
        AuditLog::query()->delete();   // записи без пользователя не создаются, но на всякий случай

        $this->actingAs($this->admin)->post(route('admin.polls.publish', $poll));

        $log = AuditLog::where('entity_type', 'poll')->where('action', 'updated')->firstOrFail();
        $this->assertSame(['status' => 'draft'], $log->old_values);
        $this->assertSame(['status' => 'published'], $log->new_values);
    }

    public function test_question_text_changes_are_logged_for_the_poll(): void
    {
        $poll = $this->makePoll([$this->qd(QuestionType::Single, 'Старый вопрос', ['Да', 'Нет'])]);
        $poll->load('questions.options');
        $this->actingAs($this->admin);

        app(PollService::class)->update($poll, [
            'title' => $poll->title, 'description' => $poll->description, 'category_id' => $poll->category_id,
            'starts_at' => null, 'ends_at' => null,
            'questions' => $poll->questions->map(fn ($q) => [
                'id' => $q->id, 'type' => $q->type, 'text' => 'Новый вопрос', 'is_required' => true,
                'min_choices' => null, 'max_choices' => null, 'scale_max' => null,
                'options' => $q->options->map(fn ($o) => ['id' => $o->id, 'text' => $o->text])->all(),
            ])->all(),
        ]);

        $log = AuditLog::where('entity_type', 'poll_questions')->firstOrFail();
        $questionId = $poll->questions[0]->id;
        $this->assertSame('Старый вопрос', $log->old_values[$questionId]['text']);
        $this->assertSame('Новый вопрос', $log->new_values[$questionId]['text']);
    }

    public function test_password_and_token_hashes_never_reach_the_log(): void
    {
        $poll = $this->makePoll();
        $this->actingAs($this->admin);

        app(ShortLinkService::class)->create(['poll_id' => $poll->id, 'name' => 'Закрытая', 'password' => 'secret12']);
        ApiToken::create(['name' => 'Токен', 'token_hash' => hash('sha256', 'abc')]);

        $link = AuditLog::where('entity_type', 'short_link')->firstOrFail();
        $token = AuditLog::where('entity_type', 'api_token')->firstOrFail();

        $this->assertArrayNotHasKey('password_hash', $link->new_values);
        $this->assertArrayNotHasKey('token_hash', $token->new_values);
        $this->assertStringNotContainsString('secret12', json_encode($link->new_values));
    }

    public function test_actions_without_authenticated_admin_are_not_logged(): void
    {
        Category::create(['title' => 'Без пользователя']);
        $this->makePoll();

        $this->assertSame(0, AuditLog::count());
    }

    public function test_audit_page_filters_by_user_entity_and_period_and_is_available_to_analyst(): void
    {
        $this->actingAs($this->admin)->post(route('admin.categories.store'), ['title' => 'Спорт']);
        $this->actingAs($this->analyst);

        $this->get(route('admin.audit.index'))->assertOk()->assertSee('Спорт')->assertSee('category');
        $this->get(route('admin.audit.index', ['entity_type' => 'poll']))->assertOk()->assertDontSee('Спорт');
        $this->get(route('admin.audit.index', ['user_id' => $this->admin->id]))->assertOk()->assertSee('Спорт');
        $this->get(route('admin.audit.index', ['user_id' => $this->analyst->id]))->assertOk()->assertDontSee('Спорт');
        $this->get(route('admin.audit.index', ['date_from' => '2099-01-01']))->assertOk()->assertDontSee('Спорт');

        auth()->logout();
        $this->get(route('admin.audit.index'))->assertRedirect(route('admin.login'));
    }

    public function test_log_entries_cannot_be_changed_or_deleted_by_the_application(): void
    {
        $this->actingAs($this->admin)->post(route('admin.categories.store'), ['title' => 'Спорт']);
        $log = AuditLog::firstOrFail();

        try {
            $log->update(['action' => 'hacked']);
            $this->fail('Изменение записи журнала должно быть запрещено.');
        } catch (\LogicException) {
        }

        try {
            $log->delete();
            $this->fail('Удаление записи журнала должно быть запрещено.');
        } catch (\LogicException) {
        }

        $this->assertSame('created', $log->fresh()->action);
    }
}