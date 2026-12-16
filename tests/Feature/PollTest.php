<?php

namespace Tests\Feature;

use App\Enums\PollStatus;
use App\Enums\QuestionType;
use App\Models\Category;
use App\Models\Option;
use App\Models\Poll;
use App\Models\Question;
use App\Models\Response;
use App\Models\ShortLink;
use App\Models\User;
use App\Services\PollService;
use App\Services\ShortLinkService;
use Database\Seeders\UserSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\AssertionFailedError;
use Tests\TestCase;

class PollTest extends TestCase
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

    // ------------------------------------------------------------ помощники

    /** Данные формы, как их присылает браузер. */
    private function form(): array
    {
        return [
            'title' => 'Новый опрос',
            'description' => 'Описание',
            'category_id' => $this->category->id,
            'questions' => [
                ['type' => 'single', 'text' => 'Любимый цвет?', 'is_required' => 1,
                    'options' => [['text' => 'Красный'], ['text' => 'Синий']]],
                ['type' => 'multiple', 'text' => 'Что любите?', 'min_choices' => 1, 'max_choices' => 2,
                    'options' => [['text' => 'Чай'], ['text' => 'Кофе'], ['text' => 'Сок']]],
                ['type' => 'scale', 'text' => 'Оцените курс', 'scale_max' => 5],
                ['type' => 'text', 'text' => 'Ваш комментарий', 'is_required' => 0],
            ],
        ];
    }

    private function formWith(string $path, mixed $value): array
    {
        $form = $this->form();
        Arr::set($form, $path, $value);

        return $form;
    }

    /** Данные для PollService (как после PollRequest::payload()). */
    private function data(array $override = []): array
    {
        return array_merge([
            'title' => 'Новый опрос',
            'description' => 'Описание',
            'category_id' => $this->category->id,
            'starts_at' => null,
            'ends_at' => null,
            'questions' => [
                $this->q(QuestionType::Single, 'Любимый цвет?', ['Красный', 'Синий']),
                $this->q(QuestionType::Multiple, 'Что любите?', ['Чай', 'Кофе', 'Сок'], ['min_choices' => 1, 'max_choices' => 2]),
                $this->q(QuestionType::Scale, 'Оцените курс', [], ['scale_max' => 5]),
                $this->q(QuestionType::Text, 'Ваш комментарий', [], ['is_required' => false]),
            ],
        ], $override);
    }

    private function q(QuestionType $type, string $text, array $options = [], array $extra = []): array
    {
        return array_merge([
            'id' => null, 'type' => $type, 'text' => $text, 'is_required' => true,
            'min_choices' => null, 'max_choices' => null, 'scale_max' => null,
            'options' => array_map(fn ($t) => ['id' => null, 'text' => $t], $options),
        ], $extra);
    }

    private function makePoll(PollStatus $status = PollStatus::Draft, array $override = []): Poll
    {
        $poll = app(PollService::class)->create($this->data($override));

        if ($status !== PollStatus::Draft) {
            $poll->status = $status;
            $poll->save();
        }

        return $poll->fresh();
    }

    /** Форма редактирования, заполненная текущим состоянием опроса из БД. */
    private function formFor(Poll $poll): array
    {
        $poll->load('questions.options');

        return [
            'title' => $poll->title,
            'description' => $poll->description,
            'category_id' => $poll->category_id,
            'questions' => $poll->questions->map(fn (Question $q) => [
                'id' => $q->id,
                'type' => $q->type->value,
                'text' => $q->text,
                'is_required' => $q->is_required ? 1 : 0,
                'min_choices' => $q->min_choices,
                'max_choices' => $q->max_choices,
                'scale_max' => $q->scale_max,
                'options' => $q->options->map(fn (Option $o) => ['id' => $o->id, 'text' => $o->text])->all(),
            ])->all(),
        ];
    }

    private function addResponse(Poll $poll): void
    {
        Response::create([
            'poll_id' => $poll->id,
            'ip' => '127.0.0.1',
            'form_issued_at' => now(),
            'submitted_at' => now(),
            'duration_seconds' => 30,
        ]);
    }

    /** assertSessionHasErrors с подписью сценария, чтобы в цикле было видно, какой случай упал. */
    private function assertErrorFor(TestResponse $response, string $errorKey, string $case): void
    {
        try {
            $response->assertSessionHasErrors($errorKey);
        } catch (AssertionFailedError) {
            $this->fail("Случай «{$case}»: нет ошибки у поля {$errorKey}");
        }
    }

    private function update(Poll $poll, array $form)
    {
        return $this->actingAs($this->admin)->put(route('admin.polls.update', $poll), $form);
    }

    // --------------------------------------------------------------- доступ

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.polls.index'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.polls.store'), $this->form())->assertRedirect(route('admin.login'));
    }

    public function test_analyst_gets_403_on_every_changing_poll_route(): void
    {
        $poll = $this->makePoll();
        $this->actingAs($this->analyst);

        $this->post(route('admin.polls.store'), $this->form())->assertForbidden();
        $this->put(route('admin.polls.update', $poll), $this->formFor($poll))->assertForbidden();
        $this->delete(route('admin.polls.destroy', $poll))->assertForbidden();
        $this->post(route('admin.polls.copy', $poll))->assertForbidden();
        $this->post(route('admin.polls.publish', $poll))->assertForbidden();
        $this->post(route('admin.polls.close', $poll))->assertForbidden();
        $this->post(route('admin.polls.reopen', $poll))->assertForbidden();

        $this->assertSame(1, Poll::count());
        $this->assertSame(PollStatus::Draft, $poll->fresh()->status);
        $this->actingAs($this->analyst)->get(route('admin.polls.index'))->assertOk();
    }

    // -------------------------------------------------------------- создание

    public function test_admin_creates_poll_as_draft_with_ordered_questions_and_options(): void
    {
        $form = $this->form();
        $form['status'] = 'published';              // подмена статуса игнорируется
        $form['starts_at'] = '2026-12-10 12:00';    // время вводится в поясе Europe/Moscow

        $this->actingAs($this->admin)
            ->post(route('admin.polls.store'), $form)
            ->assertRedirect(route('admin.polls.index'))
            ->assertSessionHas('success', 'Опрос успешно создан.');

        $poll = Poll::with('questions.options')->firstOrFail();

        $this->assertSame(PollStatus::Draft, $poll->status);
        $this->assertSame('2026-12-10 09:00', $poll->starts_at->utc()->format('Y-m-d H:i'));
        $this->assertSame(
            ['Любимый цвет?', 'Что любите?', 'Оцените курс', 'Ваш комментарий'],
            $poll->questions->pluck('text')->all()
        );
        $this->assertSame([1, 2, 3, 4], $poll->questions->pluck('position')->all());
        $this->assertSame(['Красный', 'Синий'], $poll->questions[0]->options->pluck('text')->all());
        $this->assertSame([1, 2], $poll->questions[0]->options->pluck('position')->all());
        $this->assertTrue($poll->questions[0]->is_required);
        $this->assertFalse($poll->questions[3]->is_required);
        $this->assertSame(5, $poll->questions[2]->scale_max);
        $this->assertSame([1, 2], [$poll->questions[1]->min_choices, $poll->questions[1]->max_choices]);
        $this->assertSame(0, $poll->questions[2]->options->count());
    }

    public function test_is_required_defaults_to_true_when_not_sent(): void
    {
        $form = $this->form();
        unset($form['questions'][0]['is_required']);

        $this->actingAs($this->admin)->post(route('admin.polls.store'), $form)->assertSessionDoesntHaveErrors();

        $this->assertTrue(Poll::firstOrFail()->questions()->orderBy('position')->first()->is_required);
    }

    public function test_validation_errors_are_attached_to_the_exact_question_or_option(): void
    {
        $cases = [
            'пустой текст варианта' => ['questions.0.options.0.text', '', 'questions.0.options.0.text'],
            'дубликат варианта без учёта регистра' => ['questions.0.options.1.text', 'красный', 'questions.0.options.1.text'],
            'один вариант' => ['questions.0.options', [['text' => 'Один']], 'questions.0.options'],
            'семь вариантов' => ['questions.0.options', array_map(fn ($i) => ['text' => "В$i"], range(1, 7)), 'questions.0.options'],
            'min больше max' => ['questions.1.min_choices', 3, 'questions.1.max_choices'],
            'max больше числа вариантов' => ['questions.1.max_choices', 4, 'questions.1.max_choices'],
            'min меньше 1' => ['questions.1.min_choices', 0, 'questions.1.min_choices'],
            'шкала 7' => ['questions.2.scale_max', 7, 'questions.2.scale_max'],
            'короткий текст вопроса' => ['questions.3.text', 'ab', 'questions.3.text'],
            'неизвестный тип' => ['questions.3.type', 'matrix', 'questions.3.type'],
            'нет вопросов' => ['questions', [], 'questions'],
            'неизвестная категория' => ['category_id', 999999, 'category_id'],
            'короткий заголовок' => ['title', 'ab', 'title'],
            'окончание равно началу' => ['ends_at', '2026-12-10 12:00', 'ends_at'],
        ];

        foreach ($cases as $name => [$path, $value, $errorKey]) {
            $form = $this->formWith($path, $value);
            if ($path === 'ends_at') {
                $form['starts_at'] = '2026-12-10 12:00';
            }

            $response = $this->actingAs($this->admin)->post(route('admin.polls.store'), $form);

            $this->assertErrorFor($response, $errorKey, $name);
        }

        $this->assertSame(0, Poll::count());
    }

    public function test_entered_data_is_flashed_back_when_validation_fails(): void
    {
        $form = $this->formWith('questions.1.options.2.text', '');

        $this->actingAs($this->admin)->post(route('admin.polls.store'), $form)
            ->assertSessionHasErrors('questions.1.options.2.text')
            ->assertSessionHasInput('title', 'Новый опрос')
            ->assertSessionHasInput('questions.0.text', 'Любимый цвет?')
            ->assertSessionHasInput('questions.1.options.1.text', 'Кофе');
    }

    public function test_poll_creation_is_rolled_back_entirely_on_error_at_any_step(): void
    {
        $data = $this->data();
        // третий вопрос ломает unique(question_id, text) уже после создания опроса и двух вопросов
        $data['questions'][] = $this->q(QuestionType::Single, 'Сломанный вопрос', ['Да', 'да']);

        try {
            app(PollService::class)->create($data);
            $this->fail('Ожидалось исключение БД.');
        } catch (QueryException) {
            // ожидаемо
        }

        $this->assertSame(0, Poll::withTrashed()->count());
        $this->assertSame(0, Question::count());
        $this->assertSame(0, Option::count());
    }

    // ------------------------------------------------------- редактирование

    public function test_draft_allows_adding_removing_and_changing_questions_and_options(): void
    {
        $poll = $this->makePoll();
        $form = $this->formFor($poll);

        $form['questions'][0]['options'][] = ['text' => 'Зелёный'];                      // добавить вариант
        $form['questions'][1]['options'] = array_slice($form['questions'][1]['options'], 0, 2); // убрать вариант
        $form['questions'][1]['max_choices'] = 2;
        $form['questions'][2]['type'] = 'text';                                            // сменить тип
        $form['questions'][2]['scale_max'] = null;
        $form['questions'][2]['options'] = [];
        array_pop($form['questions']);                                                     // удалить вопрос
        $form['questions'][] = ['type' => 'text', 'text' => 'Новый вопрос', 'is_required' => 1]; // добавить

        $this->update($poll, $form)->assertSessionDoesntHaveErrors()->assertRedirect(route('admin.polls.index'));

        $poll->refresh()->load('questions.options');
        $this->assertSame(['Любимый цвет?', 'Что любите?', 'Оцените курс', 'Новый вопрос'], $poll->questions->pluck('text')->all());
        $this->assertSame(['Красный', 'Синий', 'Зелёный'], $poll->questions[0]->options->pluck('text')->all());
        $this->assertCount(2, $poll->questions[1]->options);
        $this->assertSame(QuestionType::Text, $poll->questions[2]->type);
        $this->assertNull($poll->questions[2]->scale_max);
    }

    public function test_question_cannot_be_added_to_published_poll_by_direct_request(): void
    {
        $poll = $this->makePoll(PollStatus::Published);
        $form = $this->formFor($poll);
        $form['questions'][] = ['type' => 'text', 'text' => 'Подложный вопрос', 'is_required' => 1];

        $this->update($poll, $form)->assertSessionHasErrors('questions.4');

        $this->assertSame(4, $poll->questions()->count());
        $this->assertDatabaseMissing('questions', ['text' => 'Подложный вопрос']);
    }

    public function test_published_poll_structure_is_locked_even_without_responses(): void
    {
        $poll = $this->makePoll(PollStatus::Published);

        $cases = [
            'смена типа' => ['questions.0.type', 'text', 'questions.0.type'],
            'признак обязательности' => ['questions.0.is_required', 0, 'questions.0.is_required'],
            'min' => ['questions.1.min_choices', 2, 'questions.1.min_choices'],
            'max' => ['questions.1.max_choices', 3, 'questions.1.max_choices'],
            'размер шкалы' => ['questions.2.scale_max', 10, 'questions.2.scale_max'],
            'новый вариант' => ['questions.0.options.2', ['text' => 'Зелёный'], 'questions.0.options.2'],
        ];

        foreach ($cases as $name => [$path, $value, $errorKey]) {
            $form = $this->formFor($poll);
            Arr::set($form, $path, $value);

            $this->assertErrorFor($this->update($poll, $form), $errorKey, $name);
        }

        // удаление варианта и вопроса
        $form = $this->formFor($poll);
        array_pop($form['questions'][1]['options']);
        $this->update($poll, $form)->assertSessionHasErrors('questions.1.options');

        $form = $this->formFor($poll);
        array_pop($form['questions']);
        $this->update($poll, $form)->assertSessionHasErrors('questions');

        $this->assertSame(4, $poll->questions()->count());
        $this->assertSame(2, $poll->questions()->orderBy('position')->first()->options()->count());
    }

    public function test_published_poll_without_responses_allows_texts_category_period_and_order(): void
    {
        $poll = $this->makePoll(PollStatus::Published);
        $other = Category::create(['title' => 'Спорт']);

        $form = $this->formFor($poll);
        $form['title'] = 'Переименованный опрос';
        $form['category_id'] = $other->id;
        $form['starts_at'] = '2026-12-01 10:00';
        $form['ends_at'] = '2026-12-31 10:00';
        $form['questions'][0]['text'] = 'Исправленный вопрос';
        $form['questions'][0]['options'][0]['text'] = 'Алый';
        $form['questions'] = array_reverse($form['questions']);   // другой порядок

        $this->update($poll, $form)->assertSessionDoesntHaveErrors();

        $poll->refresh();
        $this->assertSame('Переименованный опрос', $poll->title);
        $this->assertSame($other->id, $poll->category_id);
        $this->assertNotNull($poll->ends_at);

        $ordered = $poll->questions()->orderBy('position')->get();
        $this->assertSame('Ваш комментарий', $ordered->first()->text);
        $this->assertSame('Исправленный вопрос', $ordered->last()->text);
        $this->assertSame('Алый', $ordered->last()->options()->orderBy('position')->first()->text);
    }

    public function test_option_texts_can_be_swapped_in_published_poll(): void
    {
        $poll = $this->makePoll(PollStatus::Published);
        $form = $this->formFor($poll);
        $form['questions'][0]['options'][0]['text'] = 'Синий';
        $form['questions'][0]['options'][1]['text'] = 'Красный';

        $this->update($poll, $form)->assertSessionDoesntHaveErrors();

        $this->assertSame(
            ['Синий', 'Красный'],
            $poll->questions()->orderBy('position')->first()->options()->orderBy('position')->pluck('text')->all()
        );
    }

    public function test_poll_with_responses_allows_only_title_description_period_and_texts(): void
    {
        $poll = $this->makePoll(PollStatus::Published);
        $this->addResponse($poll);
        $other = Category::create(['title' => 'Спорт']);

        // разрешено
        $form = $this->formFor($poll);
        $form['title'] = 'Новое название';
        $form['description'] = 'Новое описание';
        $form['ends_at'] = '2026-12-31 10:00';
        $form['questions'][0]['text'] = 'Исправленный вопрос';
        $form['questions'][0]['options'][1]['text'] = 'Голубой';
        $this->update($poll, $form)->assertSessionDoesntHaveErrors();

        $poll->refresh();
        $this->assertSame('Новое название', $poll->title);
        $this->assertSame('Голубой', $poll->questions()->orderBy('position')->first()->options()->orderBy('position')->get()[1]->text);

        // запрещено: категория
        $form = $this->formFor($poll);
        $form['category_id'] = $other->id;
        $this->update($poll, $form)->assertSessionHasErrors('category_id');

        // запрещено: порядок вопросов
        $form = $this->formFor($poll);
        $form['questions'] = array_reverse($form['questions']);
        $this->update($poll, $form)->assertSessionHasErrors('questions');

        $this->assertSame($this->category->id, $poll->fresh()->category_id);
    }

    // ---------------------------------------------------------------- статусы

    public function test_publish_close_and_reopen_follow_allowed_transitions(): void
    {
        $poll = $this->makePoll();
        $this->actingAs($this->admin);

        $this->post(route('admin.polls.close', $poll))->assertSessionHas('error');   // черновик → закрыт нельзя
        $this->assertSame(PollStatus::Draft, $poll->fresh()->status);

        $this->post(route('admin.polls.publish', $poll))->assertSessionHas('success', 'Опрос опубликован.');
        $this->assertSame(PollStatus::Published, $poll->fresh()->status);

        $this->post(route('admin.polls.publish', $poll))->assertSessionHas('error');  // повторная публикация

        $this->post(route('admin.polls.close', $poll))->assertSessionHas('success', 'Опрос закрыт.');
        $this->assertSame(PollStatus::Closed, $poll->fresh()->status);

        $this->post(route('admin.polls.reopen', $poll))->assertSessionHas('success', 'Опрос снова опубликован.');
        $this->assertSame(PollStatus::Published, $poll->fresh()->status);

        // вернуть в черновик нельзя: такого действия нет, а publish/reopen на опубликованном отклоняются
        $this->post(route('admin.polls.reopen', $poll))->assertSessionHas('error');
        $this->assertSame(PollStatus::Published, $poll->fresh()->status);
    }

    public function test_closed_poll_cannot_be_reopened_after_its_end_date(): void
    {
        $poll = $this->makePoll(PollStatus::Closed, ['ends_at' => now()->subDay()]);

        $this->actingAs($this->admin)->post(route('admin.polls.reopen', $poll))->assertSessionHas('error');
        $this->assertSame(PollStatus::Closed, $poll->fresh()->status);

        $future = $this->makePoll(PollStatus::Closed, ['ends_at' => now()->addDay()]);
        $this->post(route('admin.polls.reopen', $future))->assertSessionHas('success');
        $this->assertSame(PollStatus::Published, $future->fresh()->status);

        $noEnd = $this->makePoll(PollStatus::Closed);
        $this->post(route('admin.polls.reopen', $noEnd))->assertSessionHas('success');
    }

    public function test_poll_without_questions_cannot_be_published(): void
    {
        $poll = Poll::create(['category_id' => $this->category->id, 'title' => 'Пустой', 'description' => 'Описание']);

        $this->actingAs($this->admin)->post(route('admin.polls.publish', $poll))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'нет ни одного вопроса'));

        $this->assertNotSame(PollStatus::Published, $poll->fresh()->status);
    }

    public function test_poll_with_invalid_question_cannot_be_published(): void
    {
        $poll = Poll::create(['category_id' => $this->category->id, 'title' => 'Кривой', 'description' => 'Описание']);
        $question = $poll->questions()->create([
            'type' => 'single', 'text' => 'Вопрос?', 'is_required' => true, 'position' => 1,
        ]);
        $question->options()->create(['text' => 'Единственный', 'position' => 1]);   // нужно минимум 2

        $this->actingAs($this->admin)->post(route('admin.polls.publish', $poll))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Вопрос №1'));

        $this->assertNotSame(PollStatus::Published, $poll->fresh()->status);
    }

    // ---------------------------------------------------------- копия и удаление

    public function test_copy_creates_draft_with_numbered_title_and_copies_structure_only(): void
    {
        $poll = $this->makePoll(PollStatus::Published);
        $this->addResponse($poll);
        app(ShortLinkService::class)->create(['poll_id' => $poll->id, 'name' => 'Рассылка']);

        $this->actingAs($this->admin);
        $this->post(route('admin.polls.copy', $poll))
            ->assertRedirect(route('admin.polls.index'))
            ->assertSessionHas('success');
        $this->post(route('admin.polls.copy', $poll));
        $this->post(route('admin.polls.copy', $poll));

        $titles = Poll::where('id', '!=', $poll->id)->orderBy('id')->pluck('title')->all();
        $this->assertSame(['Новый опрос (копия)', 'Новый опрос (копия 2)', 'Новый опрос (копия 3)'], $titles);

        $copy = Poll::where('title', 'Новый опрос (копия)')->with('questions.options')->firstOrFail();
        $this->assertSame(PollStatus::Draft, $copy->status);
        $this->assertSame($poll->questions()->pluck('text')->all(), $copy->questions->pluck('text')->all());
        $this->assertSame(['Красный', 'Синий'], $copy->questions[0]->options->pluck('text')->all());
        $this->assertSame(0, ShortLink::where('poll_id', $copy->id)->count());
        $this->assertSame(0, Response::where('poll_id', $copy->id)->count());
        $this->assertSame(1, ShortLink::where('poll_id', $poll->id)->count());
    }

    public function test_poll_is_soft_deleted(): void
    {
        $poll = $this->makePoll();

        $this->actingAs($this->admin)->delete(route('admin.polls.destroy', $poll))
            ->assertRedirect(route('admin.polls.index'))
            ->assertSessionHas('success', 'Опрос успешно удалён.');

        $this->assertSoftDeleted('polls', ['id' => $poll->id]);
        $this->assertDatabaseHas('questions', ['poll_id' => $poll->id]);   // данные сохранены
    }

    // ------------------------------------------------------------------ список

    public function test_list_shows_polls_with_ten_per_page(): void
    {
        foreach (range(1, 12) as $i) {
            $this->makePoll(PollStatus::Draft, ['title' => "Опрос номер $i"]);
        }

        $this->actingAs($this->admin)->get(route('admin.polls.index'))
            ->assertOk()
            ->assertViewHas('polls', fn ($p) => count($p->items()) === 10 && $p->total() === 12);
    }

    public function test_list_query_count_does_not_depend_on_number_of_polls(): void
    {
        $this->makePoll();
        $withOne = $this->countIndexQueries();

        foreach (range(1, 8) as $i) {
            $this->makePoll(PollStatus::Draft, ['title' => "Ещё опрос $i"]);
        }

        $this->assertSame($withOne, $this->countIndexQueries());
    }

    private function countIndexQueries(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($this->admin)->get(route('admin.polls.index'))->assertOk();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}