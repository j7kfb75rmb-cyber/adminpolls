<?php

namespace Tests\Feature;

use App\Enums\QuestionType;
use App\Models\Option;
use App\Models\Question;
use App\Models\User;
use App\Services\PollService;
use App\Services\ShortLinkService;
use App\Services\StatsService;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsPolls;
use Tests\TestCase;

class ResponsesTest extends TestCase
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

    private function fullPoll()
    {
        return $this->makePoll([
            $this->qd(QuestionType::Single, 'Любимый цвет?', ['Красный', 'Синий']),
            $this->qd(QuestionType::Multiple, 'Что любите?', ['Чай', 'Кофе', 'Сок'], ['min_choices' => 1, 'max_choices' => 2]),
            $this->qd(QuestionType::Text, 'Комментарий', [], ['is_required' => false]),
        ]);
    }

    public function test_guest_is_redirected_and_both_roles_can_view_the_list(): void
    {
        $poll = $this->makePoll();

        $this->get(route('admin.polls.responses.index', $poll))->assertRedirect(route('admin.login'));
        $this->actingAs($this->analyst)->get(route('admin.polls.responses.index', $poll))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.polls.responses.index', $poll))->assertOk();
    }

    public function test_list_shows_details_and_texts_as_the_user_saw_them(): void
    {
        $poll = $this->fullPoll();
        $link = app(ShortLinkService::class)->create(['poll_id' => $poll->id, 'name' => 'Рассылка']);
        $this->addResponse($poll, [1 => 0, 2 => [0, 1], 3 => 'Хороший курс'], [
            'short_link_id' => $link->id, 'user_agent' => 'Mozilla/5.0 Test', 'duration_seconds' => 125,
            'is_suspicious' => true, 'submitted_at' => '2026-12-10 21:30:00',
        ]);

        // тексты правят после прохождения
        Option::where('text', 'Красный')->update(['text' => 'Алый']);
        Question::where('text', 'Любимый цвет?')->update(['text' => 'Новый текст вопроса']);

        $this->actingAs($this->admin)->get(route('admin.polls.responses.index', $poll))
            ->assertOk()
            ->assertSee('Любимый цвет?')              // снимок вопроса
            ->assertSee('Красный')                    // снимок варианта
            ->assertDontSee('Алый')
            ->assertDontSee('Новый текст вопроса')
            ->assertSee('Чай | Кофе')
            ->assertSee('Mozilla/5.0 Test')
            ->assertSee('Рассылка')
            ->assertSee($link->code)
            ->assertSee('02:05')
            ->assertSee('подозрительное')
            ->assertSee('11.12.2026 00:30');           // 21:30 UTC = 00:30 МСК следующего дня
    }

    public function test_deleted_link_is_marked_in_the_list(): void
    {
        $poll = $this->makePoll();
        $link = app(ShortLinkService::class)->create(['poll_id' => $poll->id, 'name' => 'Старая']);
        $this->addResponse($poll, [1 => 0], ['short_link_id' => $link->id]);
        $link->delete();

        $this->actingAs($this->admin)->get(route('admin.polls.responses.index', $poll))
            ->assertOk()->assertSee('Старая')->assertSee('ссылка удалена');
    }

    public function test_filters_by_link_period_in_variant_timezone_and_suspicious(): void
    {
        $poll = $this->makePoll();
        $a = app(ShortLinkService::class)->create(['poll_id' => $poll->id, 'name' => 'Ссылка А']);
        $b = app(ShortLinkService::class)->create(['poll_id' => $poll->id, 'name' => 'Ссылка Б']);

        // границы суток по Москве: 11 декабря = с 10.12 21:00 UTC по 11.12 20:59:59 UTC
        $this->addResponse($poll, [1 => 0], ['ip' => '10.0.0.1', 'submitted_at' => '2026-12-10 20:59:59', 'short_link_id' => $a->id]);
        $this->addResponse($poll, [1 => 0], ['ip' => '10.0.0.2', 'submitted_at' => '2026-12-10 21:00:00', 'short_link_id' => $a->id, 'is_suspicious' => true]);
        $this->addResponse($poll, [1 => 0], ['ip' => '10.0.0.3', 'submitted_at' => '2026-12-11 20:59:59', 'short_link_id' => $b->id]);
        $this->addResponse($poll, [1 => 0], ['ip' => '10.0.0.4', 'submitted_at' => '2026-12-11 21:00:00', 'short_link_id' => $b->id]);

        $this->actingAs($this->admin);

        $page = $this->get(route('admin.polls.responses.index', [$poll, 'date_from' => '2026-12-11', 'date_to' => '2026-12-11']));
        $page->assertSee('10.0.0.2')->assertSee('10.0.0.3')->assertDontSee('10.0.0.1')->assertDontSee('10.0.0.4');

        $this->get(route('admin.polls.responses.index', [$poll, 'short_link_id' => $b->id]))
            ->assertSee('10.0.0.3')->assertSee('10.0.0.4')->assertDontSee('10.0.0.1');

        $this->get(route('admin.polls.responses.index', [$poll, 'suspicious' => 1]))
            ->assertSee('10.0.0.2')->assertDontSee('10.0.0.1')->assertDontSee('10.0.0.3');

        // «по» раньше «с» → чистый список
        $this->get(route('admin.polls.responses.index', [$poll, 'date_from' => '2026-12-12', 'date_to' => '2026-12-01']))
            ->assertRedirect();
    }

    public function test_list_is_paginated_by_twenty_and_keeps_filters_in_links(): void
    {
        $poll = $this->makePoll();
        foreach (range(1, 25) as $i) {
            $this->addResponse($poll, [1 => 0], ['is_suspicious' => true]);
        }

        $this->actingAs($this->admin)->get(route('admin.polls.responses.index', [$poll, 'suspicious' => 1]))
            ->assertOk()
            ->assertViewHas('responses', fn ($p) => count($p->items()) === 20 && $p->total() === 25)
            ->assertSee('suspicious=1&amp;page=2', false);
    }

    public function test_list_query_count_does_not_depend_on_number_of_responses(): void
    {
        $poll = $this->fullPoll();
        $this->addResponse($poll, [1 => 0, 2 => [0], 3 => 'a']);

        $count = function () use ($poll): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->admin)->get(route('admin.polls.responses.index', $poll))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $one = $count();
        foreach (range(1, 10) as $i) {
            $this->addResponse($poll, [1 => 1, 2 => [1, 2], 3 => 'b']);
        }

        $this->assertSame($one, $count());
    }

    public function test_admin_can_exclude_response_and_it_leaves_statistics_but_stays_in_list(): void
    {
        $poll = $this->makePoll();
        $this->addResponse($poll, [1 => 0]);
        $response = $this->addResponse($poll, [1 => 1], ['ip' => '10.9.9.9']);

        $this->actingAs($this->admin)->post(route('admin.responses.exclude', $response))
            ->assertSessionHas('success', 'Прохождение исключено из статистики.');

        $this->assertTrue($response->fresh()->is_excluded);
        $this->assertSame(1, app(StatsService::class)->forPoll($poll)['poll']['responses_count']);

        $this->get(route('admin.polls.responses.index', $poll))->assertSee('10.9.9.9')->assertSee('исключено');

        $this->post(route('admin.responses.exclude', $response))->assertSessionHas('success', 'Отметка «исключено» снята.');
        $this->assertFalse($response->fresh()->is_excluded);
    }

    public function test_analyst_cannot_exclude_and_deleted_poll_is_read_only(): void
    {
        $poll = $this->makePoll();
        $response = $this->addResponse($poll, [1 => 0]);

        $this->actingAs($this->analyst)->post(route('admin.responses.exclude', $response))->assertForbidden();
        $this->assertFalse($response->fresh()->is_excluded);

        app(PollService::class)->delete($poll);

        $this->actingAs($this->admin)->get(route('admin.polls.responses.index', $poll))->assertOk()->assertSee('Опрос удалён');
        $this->post(route('admin.responses.exclude', $response))->assertForbidden();
    }

    private function csv($response): array
    {
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content, 'нет BOM');

        $lines = array_values(array_filter(explode("\n", substr($content, 3)), fn ($l) => $l !== ''));

        return array_map(fn ($line) => str_getcsv(rtrim($line, "\r"), ';', '"', ''), $lines);
    }

    public function test_csv_export_format_columns_and_snapshot_texts(): void
    {
        $poll = $this->fullPoll();
        $link = app(ShortLinkService::class)->create(['poll_id' => $poll->id, 'name' => 'Рассылка']);
        $this->addResponse($poll, [1 => 0, 2 => [0, 1], 3 => 'Хорошо'], [
            'short_link_id' => $link->id, 'ip' => '10.0.0.7', 'user_agent' => 'UA/1', 'duration_seconds' => 65,
        ]);
        Option::where('text', 'Красный')->update(['text' => 'Алый']);   // правка после прохождения

        $response = $this->actingAs($this->analyst)->get(route('admin.polls.responses.export', $poll));
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));

        $rows = $this->csv($response);

        $this->assertCount(2, $rows);                                   // заголовок + одно прохождение
        $this->assertSame(
            ['ID', 'Дата (МСК)', 'Ссылка', 'Код ссылки', 'IP', 'User-Agent', 'Длительность', 'Подозрительное', 'Исключено',
                'Любимый цвет?', 'Что любите?', 'Комментарий'],
            $rows[0]
        );
        $this->assertSame(['Рассылка', $link->code, '10.0.0.7', 'UA/1', '01:05', 'нет', 'нет'], array_slice($rows[1], 2, 7));
        $this->assertSame(['Красный', 'Чай | Кофе', 'Хорошо'], array_slice($rows[1], 9));   // снимок, а не «Алый»
    }

    public function test_csv_export_respects_filters_and_neutralizes_formulas(): void
    {
        $poll = $this->makePoll([$this->qd(QuestionType::Text, 'Комментарий', [], ['is_required' => false])]);
        $this->addResponse($poll, [1 => '=1+1'], ['is_suspicious' => true]);
        $this->addResponse($poll, [1 => 'обычный'], ['is_suspicious' => false]);

        $this->actingAs($this->admin);

        $all = $this->csv($this->get(route('admin.polls.responses.export', $poll)));
        $this->assertCount(3, $all);

        $suspicious = $this->csv($this->get(route('admin.polls.responses.export', [$poll, 'suspicious' => 1])));
        $this->assertCount(2, $suspicious);
        $this->assertSame("'=1+1", $suspicious[1][9]);
    }

    public function test_csv_export_requires_login(): void
    {
        $poll = $this->makePoll();

        $this->get(route('admin.polls.responses.export', $poll))->assertRedirect(route('admin.login'));
    }
}