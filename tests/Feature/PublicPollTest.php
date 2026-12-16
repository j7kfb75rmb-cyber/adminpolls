<?php

namespace Tests\Feature;

use App\Enums\QuestionType;
use App\Models\Category;
use App\Models\FormIssue;
use App\Models\Option;
use App\Models\Poll;
use App\Models\Response;
use App\Models\ResponseAnswerOption;
use App\Models\ShortLink;
use App\Services\PollService;
use App\Services\ShortLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublicPollTest extends TestCase
{
    use RefreshDatabase;

    private Poll $poll;
    private ShortLink $link;

    protected function setUp(): void
    {
        parent::setUp();

        $this->poll = $this->makePublishedPoll();
        $this->link = $this->makeLink();
    }

    // ------------------------------------------------------------ помощники

    private function makePublishedPoll(array $override = []): Poll
    {
        $poll = app(PollService::class)->create(array_merge([
            'title' => 'Оценка курса', 'description' => 'Расскажите о курсе',
            'category_id' => Category::firstOrCreate(['title' => 'Образование'])->id,
            'starts_at' => null, 'ends_at' => null,
            'questions' => [
                $this->q(QuestionType::Single, 'Любимый цвет?', ['Красный', 'Синий'], []),
                $this->q(QuestionType::Multiple, 'Что любите?', ['Чай', 'Кофе', 'Сок'], ['min_choices' => 1, 'max_choices' => 2]),
                $this->q(QuestionType::Scale, 'Оцените курс', [], ['scale_max' => 5, 'is_required' => false]),
                $this->q(QuestionType::Text, 'Ваш комментарий', [], ['is_required' => false]),
            ],
        ], $override));

        $poll->status = \App\Enums\PollStatus::Published;
        $poll->save();

        return $poll->fresh();
    }

    private function q(QuestionType $type, string $text, array $options, array $extra): array
    {
        return array_merge([
            'id' => null, 'type' => $type, 'text' => $text, 'is_required' => true,
            'min_choices' => null, 'max_choices' => null, 'scale_max' => null,
            'options' => array_map(fn ($t) => ['id' => null, 'text' => $t], $options),
        ], $extra);
    }

    private function makeLink(array $data = [], ?Poll $poll = null): ShortLink
    {
        return app(ShortLinkService::class)
            ->create(['poll_id' => ($poll ?? $this->poll)->id, 'name' => 'Тест'] + $data)
            ->fresh();
    }

    private function question(int $position): \App\Models\Question
    {
        return $this->poll->questions()->with('options')->where('position', $position)->firstOrFail();
    }

    private function token(?ShortLink $link = null, int $secondsAgo = 60): string
    {
        $link ??= $this->link;

        return FormIssue::create([
            'poll_id' => $link->poll_id, 'short_link_id' => $link->id,
            'token' => Str::random(40), 'issued_at' => now()->subSeconds($secondsAgo),
        ])->token;
    }

    private function validForm(?string $token = null): array
    {
        return [
            '_form_token' => $token ?? $this->token(),
            'answers' => [
                $this->question(1)->id => $this->question(1)->options[0]->id,
                $this->question(2)->id => [$this->question(2)->options[0]->id, $this->question(2)->options[1]->id],
                $this->question(3)->id => 4,
                $this->question(4)->id => '  Хороший курс  ',
            ],
        ];
    }

    private function open(?ShortLink $link = null)
    {
        return $this->get('/'.($link ?? $this->link)->code);
    }

    private function submit(array $form, ?ShortLink $link = null)
    {
        return $this->post('/'.($link ?? $this->link)->code, $form);
    }

    // --------------------------------------------- таблица кодов ответа (п. 5)

    public function test_unknown_code_and_draft_poll_return_standard_404(): void
    {
        $this->get('/ZZZZZZZ')->assertNotFound();

        $draft = app(PollService::class)->create([
            'title' => 'Черновик', 'description' => 'D', 'category_id' => $this->poll->category_id,
            'starts_at' => null, 'ends_at' => null,
            'questions' => [$this->q(QuestionType::Text, 'Вопрос про черновик', [], [])],
        ]);
        $link = $this->makeLink([], $draft);

        $this->open($link)->assertNotFound();
    }

    public function test_code_is_case_sensitive(): void
    {
        $this->get('/'.strtolower($this->link->code) === '/'.$this->link->code
            ? '/ZZZZZZZ'
            : '/'.strtolower($this->link->code))->assertNotFound();
    }

    public function test_deleted_link_or_deleted_poll_returns_410(): void
    {
        $deletedLink = $this->makeLink();
        $deletedLink->delete();
        $this->open($deletedLink)->assertStatus(410)->assertSee('Опрос больше не доступен');

        $otherPoll = $this->makePublishedPoll(['title' => 'Другой опрос']);
        $link = $this->makeLink([], $otherPoll);
        $otherPoll->delete();
        $this->open($link)->assertStatus(410)->assertSee('Опрос больше не доступен');
    }

    public function test_inactive_or_expired_link_returns_403_invalid_link(): void
    {
        $inactive = $this->makeLink();
        $inactive->update(['is_active' => false]);
        $this->open($inactive)->assertForbidden()->assertSee('Ссылка недействительна');

        $expired = $this->makeLink();
        $expired->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->open($expired)->assertForbidden()->assertSee('Ссылка недействительна');
    }

    public function test_closed_poll_or_poll_outside_period_returns_403_not_running(): void
    {
        $this->poll->forceFill(['status' => \App\Enums\PollStatus::Closed])->save();
        $this->open()->assertForbidden()->assertSee('Опрос не проводится');

        $this->poll->forceFill(['status' => \App\Enums\PollStatus::Published, 'ends_at' => now()->subHour()])->save();
        $this->open()->assertForbidden()->assertSee('Опрос не проводится');

        // период ещё не начался: показываем дату начала (по Москве)
        $this->poll->forceFill(['starts_at' => '2030-05-01 09:00:00', 'ends_at' => null])->save();
        $this->open()->assertForbidden()->assertSee('Опрос не проводится')->assertSee('01.05.2030 12:00');
    }

    public function test_exhausted_limit_returns_403(): void
    {
        $link = $this->makeLink(['max_completions' => 2]);
        $link->forceFill(['completions_count' => 2])->save();

        $this->open($link)->assertForbidden()->assertSee('Лимит прохождений исчерпан');
    }

    public function test_browser_that_already_passed_gets_200_notice(): void
    {
        $this->withCookie("done_{$this->link->id}", '1')->get('/'.$this->link->code)
            ->assertOk()->assertSee('Вы уже прошли этот опрос');
    }

    public function test_checks_are_applied_in_documented_order(): void
    {
        $link = $this->makeLink(['max_completions' => 1]);
        $link->forceFill(['completions_count' => 1, 'is_active' => false])->save();
        $this->poll->forceFill(['status' => \App\Enums\PollStatus::Closed])->save();

        // ссылка неактивна + опрос закрыт + лимит → сначала «Ссылка недействительна»
        $this->open($link)->assertForbidden()->assertSee('Ссылка недействительна');

        // ссылка активна: закрытый опрос раньше лимита
        $link->forceFill(['is_active' => true])->save();
        $this->open($link)->assertForbidden()->assertSee('Опрос не проводится');

        // удалённая ссылка раньше всех 403
        $link->delete();
        $this->open($link)->assertStatus(410);

        // «уже прошёл» проверяется после лимита
        $this->poll->forceFill(['status' => \App\Enums\PollStatus::Published])->save();
        $full = $this->makeLink(['max_completions' => 1]);
        $full->forceFill(['completions_count' => 1])->save();
        $this->withCookie("done_{$full->id}", '1')->get('/'.$full->code)->assertForbidden();
    }

    // ---------------------------------------------------------- страница опроса

    public function test_form_is_shown_with_poll_data_in_order_and_required_marks(): void
    {
        $this->open()
            ->assertOk()
            ->assertSee('Оценка курса')
            ->assertSee('Расскажите о курсе')
            ->assertSee('Образование')
            ->assertSeeInOrder(['Любимый цвет?', 'Что любите?', 'Оцените курс', 'Ваш комментарий'])
            ->assertSee('<span class="req">*</span>', false)
            ->assertSee('Завершить опрос');
    }

        public function test_repeated_openings_within_30_minutes_are_counted_once(): void
    {
        $this->open();
        $this->assertSame(1, $this->link->fresh()->views_count);

        $this->open();   // другой браузер (без cookie) — считается отдельным переходом
        $this->assertSame(2, $this->link->fresh()->views_count);

        // тот же браузер: cookie «уже открывал» — повторное открытие не считается
        $this->withCookie("v_{$this->link->id}", '1')->get('/'.$this->link->code);
        $this->assertSame(2, $this->link->fresh()->views_count);
    }

    // ------------------------------------------------------------- отправка

    public function test_successful_submission_saves_response_with_snapshot(): void
    {
        $this->withHeader('User-Agent', 'TestBrowser/1.0')
            ->submit($this->validForm())
            ->assertRedirect(route('public.poll.show', $this->link->code))
            ->assertSessionHas('completed_code', $this->link->code)
            ->assertCookie("done_{$this->link->id}", '1');

        $response = Response::with('answers.selectedOptions')->firstOrFail();

        $this->assertSame($this->link->id, $response->short_link_id);
        $this->assertSame('TestBrowser/1.0', $response->user_agent);
        $this->assertSame('127.0.0.1', $response->ip);
        $this->assertCount(4, $response->answers);
        $this->assertSame('Любимый цвет?', $response->answers[0]->question_text);
        $this->assertSame(['Красный'], $response->answers[0]->selectedOptions->pluck('option_text')->all());
        $this->assertSame(['Чай', 'Кофе'], $response->answers[1]->selectedOptions->pluck('option_text')->all());
        $this->assertSame(4, $response->answers[2]->number_value);
        $this->assertSame('Хороший курс', $response->answers[3]->text_value);   // обрезка пробелов
        $this->assertSame(1, $this->link->fresh()->completions_count);
    }

    public function test_thanks_text_is_shown_once_after_redirect(): void
    {
        $this->withSession(['completed_code' => $this->link->code])->get('/'.$this->link->code)
            ->assertOk()->assertSee('Спасибо за прохождение опроса');
    }

    public function test_option_from_another_question_is_validation_error_not_500(): void
    {
        $form = $this->validForm();
        $form['answers'][$this->question(1)->id] = $this->question(2)->options[0]->id;   // чужой вариант

        $this->submit($form)->assertSessionHasErrors('answers.'.$this->question(1)->id);

        $form = $this->validForm();
        $form['answers'][999999] = 1;   // несуществующий вопрос

        $this->submit($form)->assertSessionHasErrors('answers');

        $otherPoll = $this->makePublishedPoll(['title' => 'Другой']);
        $form = $this->validForm();
        $form['answers'][$this->question(1)->id] = $otherPoll->questions()->with('options')->first()->options[0]->id ?? 1;
        $this->submit($form)->assertSessionHasErrors('answers.'.$this->question(1)->id);

        $this->assertSame(0, Response::count());
    }

    public function test_answer_rules_are_checked_on_the_server_for_every_type(): void
    {
        $q1 = $this->question(1);
        $q2 = $this->question(2);
        $q3 = $this->question(3);
        $q4 = $this->question(4);

        $cases = [
            'single обязательный пропущен' => [$q1->id, null],
            'single массивом' => [$q1->id, [$q1->options[0]->id]],
            'multiple: ни одного' => [$q2->id, []],
            'multiple: больше max' => [$q2->id, $q2->options->pluck('id')->all()],
            'multiple: повторы' => [$q2->id, [$q2->options[0]->id, $q2->options[0]->id]],
            'multiple: чужой вариант' => [$q2->id, [$q1->options[0]->id]],
            'scale: 6 при шкале 5' => [$q3->id, 6],
            'scale: 0' => [$q3->id, 0],
            'scale: не число' => [$q3->id, 'abc'],
            'text: 501 символ' => [$q4->id, str_repeat('я', 501)],
        ];

        foreach ($cases as $name => [$questionId, $value]) {
            $form = $this->validForm();
            $form['answers'][$questionId] = $value;

            $this->submit($form)->assertSessionHasErrors("answers.$questionId");
            $this->assertSame(0, Response::count(), "Случай «{$name}» сохранил ответ");
        }
    }

    public function test_skipped_optional_questions_are_stored_empty(): void
    {
        $form = $this->validForm();
        unset($form['answers'][$this->question(3)->id], $form['answers'][$this->question(4)->id]);

        $this->submit($form)->assertSessionDoesntHaveErrors();

        $response = Response::with('answers')->firstOrFail();
        $this->assertCount(4, $response->answers);
        $this->assertNull($response->answers[2]->number_value);
        $this->assertNull($response->answers[3]->text_value);
    }

    public function test_unknown_form_token_is_rejected(): void
    {
        $form = $this->validForm('nonexistent-token');

        $this->submit($form)->assertSessionHasErrors('_form_token');
        $this->assertSame(0, Response::count());
    }

    public function test_link_limit_is_not_exceeded(): void
    {
        $link = $this->makeLink(['max_completions' => 1]);

        $this->submit($this->validForm($this->token($link)), $link)->assertRedirect();
        $this->assertSame(1, Response::count());

        // другой браузер, лимит исчерпан
        $this->submit($this->validForm($this->token($link)), $link)
            ->assertForbidden()->assertSee('Лимит прохождений исчерпан');

        $this->assertSame(1, Response::count());
        $this->assertSame(1, $link->fresh()->completions_count);
    }

    public function test_same_browser_cannot_pass_the_poll_twice(): void
    {
        $this->submit($this->validForm())->assertRedirect();

        $this->withCookie("done_{$this->link->id}", '1')
            ->submit($this->validForm())
            ->assertOk()->assertSee('Вы уже прошли этот опрос');

        $this->assertSame(1, Response::count());
    }

    public function test_double_submit_of_the_same_form_creates_one_response(): void
    {
        $form = $this->validForm();

        $this->submit($form)->assertRedirect();
        $this->submit($form)->assertRedirect();   // двойной клик / повтор

        $this->assertSame(1, Response::count());
        $this->assertSame(1, $this->link->fresh()->completions_count);
    }

    public function test_too_fast_submission_is_marked_suspicious(): void
    {
        // 4 вопроса × 3 с = 12 с
        $this->submit($this->validForm($this->token(null, 2)))->assertRedirect();
        $this->assertTrue(Response::firstOrFail()->is_suspicious);
        $this->assertSame(2, Response::firstOrFail()->duration_seconds);

        Response::query()->delete();
        $link = $this->makeLink();
        $this->submit($this->validForm($this->token($link, 60)), $link)->assertRedirect();
        $this->assertFalse(Response::firstOrFail()->is_suspicious);
    }

    public function test_changing_option_text_does_not_change_saved_answer(): void
    {
        $this->submit($this->validForm())->assertRedirect();

        $option = $this->question(1)->options[0];
        Option::whereKey($option->id)->update(['text' => 'Алый']);   // правка текста варианта

        $this->assertSame('Красный', ResponseAnswerOption::where('option_id', $option->id)->firstOrFail()->option_text);
        $this->assertSame('Алый', Option::find($option->id)->text);   // актуальный текст — для статистики
    }

    public function test_more_than_ten_submissions_per_minute_from_one_ip_return_429(): void
    {
        foreach (range(1, 10) as $i) {
            $this->submit(['_form_token' => 'x'])->assertStatus(302);
        }

        $this->submit(['_form_token' => 'x'])->assertStatus(429);
    }

    // ------------------------------------------------- доп. функция B: пароль

    public function test_password_protected_link_hides_the_form_until_unlocked(): void
    {
        $link = $this->makeLink(['password' => 'secret12']);

        $this->open($link)->assertOk()->assertSee('Опрос защищён паролем')->assertDontSee('Любимый цвет?');

        $this->post('/'.$link->code, ['link_password' => 'wrong'])->assertSessionHasErrors('link_password');

        $this->post('/'.$link->code, ['link_password' => 'secret12'])
            ->assertRedirect(route('public.poll.show', $link->code))
            ->assertSessionHas('unlocked_links', [$link->id]);

        $this->withSession(['unlocked_links' => [$link->id]])->get('/'.$link->code)
            ->assertOk()->assertSee('Любимый цвет?');
    }

    public function test_answers_are_not_accepted_without_the_password(): void
    {
        $link = $this->makeLink(['password' => 'secret12']);

        $this->submit($this->validForm($this->token($link)), $link)->assertSessionHasErrors('link_password');

        $this->assertSame(0, Response::count());
    }

    public function test_five_wrong_passwords_block_input_for_ten_minutes(): void
    {
        $link = $this->makeLink(['password' => 'secret12']);

        foreach (range(1, 5) as $i) {
            $this->post('/'.$link->code, ['link_password' => 'wrong'.$i])->assertSessionHasErrors('link_password');
        }

        // даже верный пароль в период блокировки не принимается
        $this->post('/'.$link->code, ['link_password' => 'secret12'])
            ->assertSessionHasErrors('link_password')
            ->assertSessionMissing('unlocked_links');

        $this->travel(11)->minutes();

        $this->post('/'.$link->code, ['link_password' => 'secret12'])
            ->assertSessionHas('unlocked_links', [$link->id]);
    }
}
