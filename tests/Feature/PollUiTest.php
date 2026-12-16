<?php

namespace Tests\Feature;

use App\Enums\PollStatus;
use App\Enums\QuestionType;
use App\Models\Category;
use App\Models\Poll;
use App\Models\Response;
use App\Models\User;
use App\Services\PollService;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PollUiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $analyst;
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UserSeeder::class);
        $this->admin = User::where('login', 'admin')->firstOrFail();
        $this->analyst = User::where('login', 'analyst')->firstOrFail();
        $this->category = Category::create(['title' => 'Образование']);
    }

    private function makePoll(string $title, PollStatus $status = PollStatus::Draft, ?Category $category = null, string $questionText = 'Любимый цвет?'): Poll
    {
        $poll = app(PollService::class)->create([
            'title' => $title,
            'description' => 'Описание',
            'category_id' => ($category ?? $this->category)->id,
            'starts_at' => null,
            'ends_at' => null,
            'questions' => [[
                'id' => null, 'type' => QuestionType::Single, 'text' => $questionText, 'is_required' => true,
                'min_choices' => null, 'max_choices' => null, 'scale_max' => null,
                'options' => [['id' => null, 'text' => 'Красный'], ['id' => null, 'text' => 'Синий']],
            ]],
        ]);

        if ($status !== PollStatus::Draft) {
            $poll->status = $status;
            $poll->save();
        }

        return $poll->fresh();
    }

    private function addResponses(Poll $poll, int $count): void
    {
        foreach (range(1, $count) as $i) {
            Response::create([
                'poll_id' => $poll->id, 'ip' => '127.0.0.1', 'form_issued_at' => now(),
                'submitted_at' => now(), 'duration_seconds' => 30,
            ]);
        }
    }

    private function listedTitles(array $query = []): array
    {
        $titles = [];

        $this->actingAs($this->admin)
            ->get(route('admin.polls.index', $query))
            ->assertOk()
            ->assertViewHas('polls', function ($page) use (&$titles) {
                $titles = collect($page->items())->pluck('title')->all();

                return true;
            });

        return $titles;
    }

    // ------------------------------------------------------------------ форма

    public function test_admin_sees_create_form_with_dynamic_question_editor(): void
    {
        $this->actingAs($this->admin)->get(route('admin.polls.create'))
            ->assertOk()
            ->assertSee('id="questions-root"', false)
            ->assertSee('id="add-question"', false)
            ->assertSee('"mode":"full"', false);
    }

    public function test_analyst_cannot_open_create_or_edit_forms_and_guest_is_redirected(): void
    {
        $poll = $this->makePoll('Опрос');

        $this->actingAs($this->analyst);
        $this->get(route('admin.polls.create'))->assertForbidden();
        $this->get(route('admin.polls.edit', $poll))->assertForbidden();

        auth()->logout();
        $this->get(route('admin.polls.create'))->assertRedirect(route('admin.login'));
    }

    public function test_edit_form_mode_depends_on_poll_state(): void
    {
        $draft = $this->makePoll('Черновик');
        $published = $this->makePoll('Опубликованный', PollStatus::Published);
        $withAnswers = $this->makePoll('С ответами', PollStatus::Published);
        $this->addResponses($withAnswers, 1);

        $this->actingAs($this->admin);

        $this->get(route('admin.polls.edit', $draft))
            ->assertOk()->assertSee('"mode":"full"', false)->assertSee('id="add-question"', false);

        $this->get(route('admin.polls.edit', $published))
            ->assertOk()->assertSee('"mode":"locked"', false)->assertDontSee('id="add-question"', false);

        $this->get(route('admin.polls.edit', $withAnswers))
            ->assertOk()->assertSee('"mode":"texts"', false)->assertDontSee('id="add-question"', false);
    }

    public function test_edit_form_contains_current_poll_data(): void
    {
        $poll = $this->makePoll('Мой опрос', PollStatus::Draft, null, 'Особенный вопрос');

        $this->actingAs($this->admin)->get(route('admin.polls.edit', $poll))
            ->assertOk()
            ->assertSee('value="Мой опрос"', false)
            ->assertSee('Особенный вопрос')
            ->assertSee('Красный');
    }

    public function test_question_text_cannot_break_out_of_the_embedded_json(): void
    {
        $poll = $this->makePoll('XSS', PollStatus::Draft, null, '</script><script>alert(1)</script>');

        $this->actingAs($this->admin)->get(route('admin.polls.edit', $poll))
            ->assertOk()
            ->assertDontSee('</script><script>alert(1)', false);
    }

    public function test_form_keeps_dynamic_questions_and_shows_errors_after_validation_failure(): void
    {
        $form = [
            'title' => 'Сохранённый заголовок',
            'description' => 'Описание',
            'category_id' => $this->category->id,
            'questions' => [
                ['type' => 'single', 'text' => 'Динамический вопрос', 'is_required' => 1,
                    'options' => [['text' => 'Первый вариант'], ['text' => '']]],
                ['type' => 'text', 'text' => 'Второй вопрос', 'is_required' => 0],
            ],
        ];

        $this->actingAs($this->admin)
            ->from(route('admin.polls.create'))
            ->followingRedirects()
            ->post(route('admin.polls.store'), $form)
            ->assertOk()
            ->assertSee('value="Сохранённый заголовок"', false)
            ->assertSee('Динамический вопрос')
            ->assertSee('Первый вариант')
            ->assertSee('Второй вопрос')
            ->assertSee('questions.0.options.1.text', false)
            ->assertSee('Укажите текст варианта.');

        $this->assertSame(0, Poll::count());
    }

    // ----------------------------------------------------------------- список

    public function test_list_filters_by_category_and_status(): void
    {
        $sport = Category::create(['title' => 'Спорт']);
        $this->makePoll('Образование черновик');
        $this->makePoll('Образование опубликован', PollStatus::Published);
        $this->makePoll('Спорт опубликован', PollStatus::Published, $sport);

        $this->assertEqualsCanonicalizing(
            ['Спорт опубликован'],
            $this->listedTitles(['category_id' => $sport->id])
        );
        $this->assertEqualsCanonicalizing(
            ['Образование опубликован', 'Спорт опубликован'],
            $this->listedTitles(['status' => 'published'])
        );
        $this->assertSame(
            ['Спорт опубликован'],
            $this->listedTitles(['status' => 'published', 'category_id' => $sport->id])
        );
    }

    public function test_list_searches_by_title_and_treats_like_wildcards_literally(): void
    {
        $this->makePoll('Обычный опрос');
        $this->makePoll('Скидка 100% успех');
        $this->makePoll('Курс по backend');

        $this->assertSame(['Курс по backend'], $this->listedTitles(['search' => 'backend']));
        $this->assertSame(['Скидка 100% успех'], $this->listedTitles(['search' => '%']));
        $this->assertSame([], $this->listedTitles(['search' => '_']));
    }

    public function test_list_sorts_by_created_date_and_by_number_of_responses(): void
    {
        $few = $this->makePoll('Мало ответов');
        $many = $this->makePoll('Много ответов');
        $none = $this->makePoll('Без ответов');
        $this->addResponses($few, 1);
        $this->addResponses($many, 3);

        $few->forceFill(['created_at' => now()->subDays(3)])->save();
        $many->forceFill(['created_at' => now()->subDays(2)])->save();
        $none->forceFill(['created_at' => now()->subDay()])->save();

        $this->assertSame(['Без ответов', 'Много ответов', 'Мало ответов'], $this->listedTitles(['sort' => 'created_desc']));
        $this->assertSame(['Мало ответов', 'Много ответов', 'Без ответов'], $this->listedTitles(['sort' => 'created_asc']));
        $this->assertSame(['Много ответов', 'Мало ответов', 'Без ответов'], $this->listedTitles(['sort' => 'responses_desc']));
        $this->assertSame('Без ответов', $this->listedTitles(['sort' => 'responses_asc'])[0]);
    }

    public function test_pagination_links_keep_filters(): void
    {
        foreach (range(1, 12) as $i) {
            $this->makePoll("Черновик $i");
        }
        $this->makePoll('Опубликованный', PollStatus::Published);

        $this->actingAs($this->admin)
            ->get(route('admin.polls.index', ['status' => 'draft', 'sort' => 'created_asc']))
            ->assertOk()
            ->assertViewHas('polls', fn ($p) => $p->total() === 12 && count($p->items()) === 10)
            ->assertSee('status=draft&amp;sort=created_asc&amp;page=2', false);
    }

    public function test_invalid_filter_values_reset_to_clean_list(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('admin.polls.index', ['status' => 'bogus']))->assertRedirect(route('admin.polls.index'));
        $this->get(route('admin.polls.index', ['sort' => 'bogus']))->assertRedirect(route('admin.polls.index'));
        $this->get(route('admin.polls.index', ['category_id' => 'abc']))->assertRedirect(route('admin.polls.index'));
    }

    public function test_deleted_polls_are_shown_on_separate_read_only_page(): void
    {
        $alive = $this->makePoll('Живой опрос');
        $deleted = $this->makePoll('Удалённый опрос');
        app(PollService::class)->delete($deleted);

        $this->actingAs($this->admin);

        $this->assertSame(['Живой опрос'], $this->listedTitles());

        $this->get(route('admin.polls.trashed'))
            ->assertOk()
            ->assertSee('Удалённый опрос')
            ->assertDontSee('Живой опрос')
            ->assertDontSee('Восстановить');

        $this->get(route('admin.polls.edit', $deleted))->assertNotFound();
    }
}