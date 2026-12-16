<?php

namespace App\Services;

use App\Models\Poll;
use App\Support\Percent;
use Illuminate\Support\Facades\DB;

/**
 * Статистика только средствами SQL (GROUP BY / COUNT / оконная функция).
 * Число запросов не зависит ни от количества вопросов, ни от количества ответов:
 * всегда 1 (счётчик) + 2 (вопросы, варианты) + 4 (агрегаты).
 */
class StatsService
{
    public function __construct(private readonly ResponseFilter $filter)
    {
    }

    public function forPoll(Poll $poll, array $filters = []): array
    {
        // исключённые прохождения не учитываются нигде
        $ids = fn () => $this->filter->apply(
            DB::table('responses')->select('id')->where('poll_id', $poll->id)->where('is_excluded', false),
            $filters
        );

        $responsesCount = $this->filter->apply(
            DB::table('responses')->where('poll_id', $poll->id)->where('is_excluded', false),
            $filters
        )->count();

        $questions = $poll->questions()->with('options')->get();

        // 1) сколько раз выбран каждый вариант
        $optionCounts = DB::table('response_answer_options as o')
            ->join('response_answers as a', 'a.id', '=', 'o.response_answer_id')
            ->whereIn('a.response_id', $ids())
            ->whereNotNull('o.option_id')
            ->groupBy('o.option_id')
            ->selectRaw('o.option_id, COUNT(*) AS c')
            ->pluck('c', 'option_id');

        // 2) сколько ответили на каждый вопрос
        $answered = DB::table('response_answers as a')
            ->whereIn('a.response_id', $ids())
            ->whereNotNull('a.question_id')
            ->groupBy('a.question_id')
            ->selectRaw('a.question_id, SUM(CASE WHEN a.number_value IS NOT NULL OR a.text_value IS NOT NULL
                OR EXISTS (SELECT 1 FROM response_answer_options x WHERE x.response_answer_id = a.id)
                THEN 1 ELSE 0 END) AS answered')
            ->pluck('answered', 'question_id');

        // 3) распределение по шкале
        $distribution = DB::table('response_answers as a')
            ->whereIn('a.response_id', $ids())
            ->whereNotNull('a.number_value')
            ->groupBy('a.question_id', 'a.number_value')
            ->selectRaw('a.question_id, a.number_value, COUNT(*) AS c')
            ->get()
            ->groupBy('question_id');

        // 4) 10 последних свободных ответов по каждому вопросу (оконная функция MySQL 8)
        $ranked = DB::table('response_answers as a')
            ->whereIn('a.response_id', $ids())
            ->whereNotNull('a.text_value')
            ->selectRaw('a.question_id, a.text_value, ROW_NUMBER() OVER (PARTITION BY a.question_id ORDER BY a.id DESC) AS rn');

        $texts = DB::query()->fromSub($ranked, 't')
            ->where('t.rn', '<=', 10)
            ->orderBy('t.question_id')->orderBy('t.rn')
            ->get(['t.question_id', 't.text_value'])
            ->groupBy('question_id');

        $result = [];

        foreach ($questions as $question) {
            $n = (int) ($answered[$question->id] ?? 0);

            $item = [
                'id' => $question->id,
                'type' => $question->type->value,
                'text' => $question->text,
                'position' => $question->position,
                'is_required' => (bool) $question->is_required,
                'answered' => $n,
                'skipped' => max(0, $responsesCount - $n),
            ];

            switch ($question->type->value) {
                case 'single':
                    $counts = [];
                    foreach ($question->options as $option) {
                        $counts[$option->id] = (int) ($optionCounts[$option->id] ?? 0);
                    }
                    $percents = Percent::largestRemainder($counts);   // порядок = порядковый номер варианта
                    $item['options'] = $this->options($question, $counts, $percents);
                    break;

                case 'multiple':
                    $counts = [];
                    $percents = [];
                    foreach ($question->options as $option) {
                        $counts[$option->id] = (int) ($optionCounts[$option->id] ?? 0);
                        // доля от числа респондентов, ответивших на вопрос; сумма может превышать 100
                        $percents[$option->id] = $n > 0 ? (int) round($counts[$option->id] / $n * 100) : 0;
                    }
                    $item['options'] = $this->options($question, $counts, $percents);
                    break;

                case 'scale':
                    $dist = [];
                    for ($v = 1; $v <= $question->scale_max; $v++) {
                        $dist[$v] = 0;
                    }
                    foreach ($distribution[$question->id] ?? [] as $row) {
                        $dist[(int) $row->number_value] = (int) $row->c;
                    }
                    $sum = 0;
                    foreach ($dist as $value => $count) {
                        $sum += $value * $count;
                    }
                    $item['distribution'] = $dist;
                    $item['average'] = $n > 0 ? round($sum / $n, 2) : null;
                    $item['median'] = $this->median($dist, $n);
                    break;

                default:
                    $item['answers'] = isset($texts[$question->id]) ? $texts[$question->id]->pluck('text_value')->all() : [];
            }

            $result[] = $item;
        }

        return [
            'poll' => [
                'id' => $poll->id,
                'title' => $poll->title,
                'status' => $poll->status->value,
                'responses_count' => $responsesCount,
            ],
            'questions' => $result,
        ];
    }

    private function options($question, array $counts, array $percents): array
    {
        return $question->options->map(fn ($o) => [
            'id' => $o->id,
            'text' => $o->text,
            'count' => $counts[$o->id],
            'percent' => $percents[$o->id],
        ])->all();
    }

    private function median(array $dist, int $n): int|float|null
    {
        if ($n === 0) {
            return null;
        }

        $m = ($this->valueAt($dist, intdiv($n + 1, 2)) + $this->valueAt($dist, intdiv($n, 2) + 1)) / 2;

        return floor($m) == $m ? (int) $m : $m;
    }

    /** Значение на позиции $position в отсортированном ряду, заданном распределением. */
    private function valueAt(array $dist, int $position): int
    {
        $cumulative = 0;

        foreach ($dist as $value => $count) {
            $cumulative += $count;
            if ($cumulative >= $position) {
                return (int) $value;
            }
        }

        return 0;
    }
}