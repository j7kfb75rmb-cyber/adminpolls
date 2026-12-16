<?php

namespace Tests\Feature;

use App\Enums\QuestionType;
use App\Models\Response;
use App\Models\ResponseAnswer;
use App\Models\ResponseAnswerOption;
use App\Models\ShortLink;
use App\Models\User;
use App\Services\PollService;
use App\Services\ShortLinkService;
use App\Services\StatsService;
use Carbon\Carbon;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsPolls;
use Tests\TestCase;

class StatsTest extends TestCase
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

    private function stats($poll, array $filters = []): array
    {
        return app(StatsService::class)->forPoll($poll, $filters);
    }

    public function test_three_options_with_one_answer_each_give_34_33_33(): void
    {
        $poll = $this->makePoll();
        foreach ([0, 1, 2] as $index) {
            $this->addResponse($poll, [1 => $index]);
        }

        $options = $this->stats($poll)['questions'][0]['options'];

        $this->assertSame([34, 33, 33], array_column($options, 'percent'));
        $this->assertSame([1, 1, 1], array_column($options, 'count'));
    }

    public function test_statistics_for_every_question_type_without_excluded_responses(): void
    {
        $poll = $this->makePoll([
            $this->qd(QuestionType::Single, 'Любимый цвет?', ['Красный', 'Синий', 'Зелёный']),
            $this->qd(QuestionType::Multiple, 'Что любите?', ['Чай', 'Кофе', 'Сок'], ['min_choices' => 1, 'max_choices' => 2]),
            $this->qd(QuestionType::Scale, 'Оцените курс', [], ['scale_max' => 5, 'is_required' => false]),
            $this->qd(QuestionType::Text, 'Комментарий', [], ['is_required' => false]),
        ]);

        $this->addResponse($poll, [1 => 0, 2 => [0, 1], 3 => 5, 4 => 'a']);
        $this->addResponse($poll, [1 => 0, 2 => [0], 3 => 3, 4 => 'b']);
        $this->addResponse($poll, [1 => 1, 2 => [1, 2], 3 => 4]);
        $this->addResponse($poll, [1 => 2, 2 => [2], 3 => 1, 4 => 'excluded'], ['is_excluded' => true]);

        $s = $this->stats($poll);
        [$single, $multiple, $scale, $text] = $s['questions'];

        $this->assertSame(3, $s['poll']['responses_count']);   // исключённое не считается

        $this->assertSame(3, $single['answered']);
        $this->assertSame([2, 1, 0], array_column($single['options'], 'count'));
        $this->assertSame([67, 33, 0], array_column($single['options'], 'percent'));
        $this->assertSame(100, array_sum(array_column($single['options'], 'percent')));

        $this->assertSame([2, 2, 1], array_column($multiple['options'], 'count'));
        $this->assertSame([67, 67, 33], array_column($multiple['options'], 'percent'));   // сумма > 100 допустима

        $this->assertSame(3, $scale['answered']);
        $this->assertSame([1 => 0, 2 => 0, 3 => 1, 4 => 1, 5 => 1], $scale['distribution']);
        $this->assertEquals(4.0, $scale['average']);
        $this->assertSame(4, $scale['median']);

        $this->assertSame(2, $text['answered']);
        $this->assertSame(['b', 'a'], $text['answers']);
        $this->assertSame(1, $text['skipped']);
    }

    public function test_median_of_even_count_and_average_are_rounded_correctly(): void
    {
        $poll = $this->makePoll([$this->qd(QuestionType::Scale, 'Оцените курс', [], ['scale_max' => 10])]);
        foreach ([1, 2, 4, 10] as $value) {
            $this->addResponse($poll, [1 => $value]);
        }

        $scale = $this->stats($poll)['questions'][0];

        $this->assertSame(3, $scale['median']);          // (2 + 4) / 2
        $this->assertEquals(4.25, $scale['average']);
    }

    public function test_only_ten_latest_text_answers_are_returned(): void
    {
        $poll = $this->makePoll([$this->qd(QuestionType::Text, 'Комментарий', [], ['is_required' => false])]);
        foreach (range(1, 12) as $i) {
            $this->addResponse($poll, [1 => "ответ $i"]);
        }

        $text = $this->stats($poll)['questions'][0];

        $this->assertSame(12, $text['answered']);
        $this->assertCount(10, $text['answers']);
        $this->assertSame('ответ 12', $text['answers'][0]);
    }

    public function test_statistics_can_be_filtered_by_link_and_period(): void
    {
        $poll = $this->makePoll();
        $a = app(ShortLinkService::class)->create(['poll_id' => $poll->id, 'name' => 'A']);
        $b = app(ShortLinkService::class)->create(['poll_id' => $poll->id, 'name' => 'B']);

        $this->addResponse($poll, [1 => 0], ['short_link_id' => $a->id, 'submitted_at' => '2026-12-10 10:00:00']);
        $this->addResponse($poll, [1 => 0], ['short_link_id' => $b->id, 'submitted_at' => '2026-12-12 10:00:00']);

        $this->assertSame(1, $this->stats($poll, ['short_link_id' => $a->id])['poll']['responses_count']);
        $this->assertSame(1, $this->stats($poll, [
            'from' => Carbon::parse('2026-12-11 00:00:00'), 'to' => Carbon::parse('2026-12-13 00:00:00'),
        ])['poll']['responses_count']);
        $this->assertSame(2, $this->stats($poll)['poll']['responses_count']);
    }

    public function test_number_of_sql_queries_does_not_depend_on_questions_or_responses(): void
    {
        $small = $this->makePoll([
            $this->qd(QuestionType::Single, 'Первый вопрос', ['Да', 'Нет']),
            $this->qd(QuestionType::Text, 'Второй вопрос', [], ['is_required' => false]),
        ]);
        $this->addResponse($small, [1 => 0]);

        $big = $this->makePoll(array_map(
            fn ($i) => $this->qd(QuestionType::Single, "Вопрос номер $i", ['Да', 'Нет']),
            range(1, 20)
        ));
        $this->artisan('polls:fake-responses', ['poll' => $big->id, 'count' => 200])->assertSuccessful();

        $count = function ($poll): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->stats($poll);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $this->assertSame($count($small), $count($big));
    }

    public function test_stats_page_shows_plural_forms_and_is_available_to_analyst(): void
    {
        $poll = $this->makePoll();
        foreach (range(1, 21) as $i) {
            $this->addResponse($poll, [1 => 0]);
        }

        $this->actingAs($this->analyst)->get(route('admin.polls.stats', $poll))
            ->assertOk()
            ->assertSee('ответили 21')
            ->assertSee('21 ответ (100 %)')
            ->assertSee('0 ответов (0 %)');
    }

    public function test_stats_page_for_deleted_poll_is_read_only_and_escapes_text_answers(): void
    {
        $poll = $this->makePoll([$this->qd(QuestionType::Text, 'Комментарий', [], ['is_required' => false])]);
        $this->addResponse($poll, [1 => '<script>alert(1)</script>']);
        app(PollService::class)->delete($poll);

        $this->actingAs($this->admin)->get(route('admin.polls.stats', $poll))
            ->assertOk()
            ->assertSee('Опрос удалён')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_fake_responses_command_generates_valid_data(): void
    {
        $poll = $this->makePoll([
            $this->qd(QuestionType::Single, 'Любимый цвет?', ['Красный', 'Синий']),
            $this->qd(QuestionType::Multiple, 'Что любите?', ['Чай', 'Кофе', 'Сок'], ['min_choices' => 1, 'max_choices' => 2]),
            $this->qd(QuestionType::Scale, 'Оцените курс', [], ['scale_max' => 5, 'is_required' => false]),
            $this->qd(QuestionType::Text, 'Комментарий', [], ['is_required' => false]),
        ]);

        $this->artisan('polls:fake-responses', ['poll' => $poll->id, 'count' => 30])->assertSuccessful();

        $responseIds = Response::where('poll_id', $poll->id)->pluck('id');
        $this->assertCount(30, $responseIds);
        $this->assertSame(120, ResponseAnswer::whereIn('response_id', $responseIds)->count());

        // обязательный single: ровно один вариант в каждом прохождении
        $singleAnswers = ResponseAnswer::whereIn('response_id', $responseIds)->where('question_position', 1)->pluck('id');
        $this->assertSame(30, ResponseAnswerOption::whereIn('response_answer_id', $singleAnswers)->count());

        // обязательный multiple: от min до max вариантов
        foreach (ResponseAnswer::whereIn('response_id', $responseIds)->where('question_position', 2)->withCount('selectedOptions')->get() as $answer) {
            $this->assertGreaterThanOrEqual(1, $answer->selected_options_count);
            $this->assertLessThanOrEqual(2, $answer->selected_options_count);
        }

        $this->assertEquals(30, ShortLink::where('poll_id', $poll->id)->sum('completions_count'));

        $this->artisan('polls:fake-responses', ['poll' => 999999, 'count' => 5])->assertFailed();
        $this->artisan('polls:fake-responses', ['poll' => $poll->id, 'count' => 0])->assertFailed();
    }
}