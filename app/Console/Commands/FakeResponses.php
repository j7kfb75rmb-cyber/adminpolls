<?php

namespace App\Console\Commands;

use App\Enums\QuestionType;
use App\Models\Poll;
use App\Models\ShortLink;
use App\Services\ShortLinkService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FakeResponses extends Command
{
    protected $signature = 'polls:fake-responses {poll : ID опроса} {count : Сколько прохождений создать}';

    protected $description = 'Генерирует корректные случайные прохождения опроса (для проверки статистики и CSV)';

    private const BATCH = 500;
    private const CHUNK = 1000;   // строк на один INSERT (лимит плейсхолдеров MySQL — 65535)

    private const AGENTS = [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/124.0',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_4) Safari/605.1.15',
        'Mozilla/5.0 (X11; Linux x86_64) Firefox/125.0',
        'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) Mobile/15E148',
    ];

    private const PHRASES = [
        'Всё понравилось', 'Хотелось бы больше практики', 'Отличный преподаватель',
        'Материал слишком сложный', 'Нормально', 'Было интересно, спасибо',
    ];

    public function handle(): int
    {
        $poll = Poll::with('questions.options')->find($this->argument('poll'));
        $count = (int) $this->argument('count');

        if ($poll === null) {
            $this->error('Опрос не найден.');

            return self::FAILURE;
        }
        if ($count < 1 || $count > 1_000_000) {
            $this->error('Количество должно быть от 1 до 1 000 000.');

            return self::FAILURE;
        }
        if ($poll->questions->isEmpty()) {
            $this->error('В опросе нет вопросов.');

            return self::FAILURE;
        }

        $links = ShortLink::where('poll_id', $poll->id)->get();
        if ($links->isEmpty()) {
            $links = collect([app(ShortLinkService::class)->create(['poll_id' => $poll->id, 'name' => 'Тестовая ссылка'])]);
        }

        $perLink = [];   // сколько прохождений создано на каждую ссылку
        $bar = $this->output->createProgressBar($count);

        for ($left = $count; $left > 0; $left -= self::BATCH) {
            $size = min(self::BATCH, $left);

            // insertBatch возвращает счётчики по ссылкам, а мы их суммируем здесь
            $batch = DB::transaction(fn () => $this->insertBatch($poll, $links, $size));

            foreach ($batch as $linkId => $n) {
                $perLink[$linkId] = ($perLink[$linkId] ?? 0) + $n;
            }

            $bar->advance($size);
        }

        $bar->finish();
        $this->newLine();

        foreach ($perLink as $linkId => $n) {
            ShortLink::whereKey($linkId)->update([
                'completions_count' => DB::raw("completions_count + {$n}"),
                'views_count' => DB::raw('views_count + '.($n + intdiv($n, 3))),
            ]);
        }

        $this->info("Создано прохождений: {$count}.");

        return self::SUCCESS;
    }

    /** Создаёт одну пачку прохождений и возвращает [id ссылки => сколько прохождений]. */
    private function insertBatch(Poll $poll, $links, int $size): array
    {
        $perLink = [];
        $now = now();
        $threshold = config('polls.suspicious_seconds_per_question') * $poll->questions->count();
        $rows = [];

        for ($i = 0; $i < $size; $i++) {
            $submitted = Carbon::now()->subSeconds(random_int(0, 30 * 86400));
            $duration = random_int(1, 5) === 1
                ? random_int(1, max(1, $threshold - 1))          // ~20 % «подозрительных»
                : random_int($threshold, $threshold + 300);
            $link = $links->random();
            $perLink[$link->id] = ($perLink[$link->id] ?? 0) + 1;

            $rows[] = [
                'poll_id' => $poll->id, 'short_link_id' => $link->id, 'form_issue_id' => null,
                'ip' => random_int(11, 223).'.'.random_int(0, 255).'.'.random_int(0, 255).'.'.random_int(1, 254),
                'user_agent' => self::AGENTS[array_rand(self::AGENTS)],
                'form_issued_at' => $submitted->copy()->subSeconds($duration),
                'submitted_at' => $submitted, 'duration_seconds' => $duration,
                'is_suspicious' => $duration < $threshold, 'is_excluded' => false,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }

        $responseIds = $this->insertAndGetIds('responses', $rows);

        // ответы: по строке на каждый вопрос, как при настоящем прохождении
        $answerRows = [];
        $optionPlan = [];   // индекс строки ответа => [id вариантов]

        foreach ($responseIds as $responseId) {
            foreach ($poll->questions as $question) {
                $skip = ! $question->is_required && random_int(1, 5) === 1;
                $optionIds = [];
                $number = null;
                $text = null;

                if (! $skip) {
                    switch ($question->type) {
                        case QuestionType::Single:
                            $optionIds = [$question->options->random()->id];
                            break;
                        case QuestionType::Multiple:
                            $take = random_int($question->min_choices, $question->max_choices);
                            $optionIds = $question->options->random($take)->pluck('id')->all();
                            break;
                        case QuestionType::Scale:
                            $number = random_int(1, $question->scale_max);
                            break;
                        case QuestionType::Text:
                            $text = self::PHRASES[array_rand(self::PHRASES)];
                            break;
                    }
                }

                $optionPlan[count($answerRows)] = $optionIds;
                $answerRows[] = [
                    'response_id' => $responseId, 'question_id' => $question->id,
                    'question_position' => $question->position, 'question_type' => $question->type->value,
                    'question_text' => $question->text, 'number_value' => $number, 'text_value' => $text,
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }

        $answerIds = $this->insertAndGetIds('response_answers', $answerRows);

        $optionTexts = $poll->questions->flatMap->options->pluck('text', 'id');
        $optionRows = [];

        foreach ($optionPlan as $index => $optionIds) {
            foreach ($optionIds as $optionId) {
                $optionRows[] = [
                    'response_answer_id' => $answerIds[$index],
                    'option_id' => $optionId,
                    'option_text' => $optionTexts[$optionId],
                ];
            }
        }

        foreach (array_chunk($optionRows, self::CHUNK) as $chunk) {
            DB::table('response_answer_options')->insert($chunk);
        }

        return $perLink;
    }

    /** Вставка пачками; id берутся по возрастанию после максимального id до вставки (команда однопоточна). */
    private function insertAndGetIds(string $table, array $rows): array
    {
        $before = (int) DB::table($table)->max('id');

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table($table)->insert($chunk);
        }

        return DB::table($table)->where('id', '>', $before)->orderBy('id')->pluck('id')->all();
    }
}