<?php

namespace Tests\Concerns;

use App\Enums\PollStatus;
use App\Enums\QuestionType;
use App\Models\Category;
use App\Models\Poll;
use App\Models\Response;
use App\Models\ResponseAnswer;
use App\Models\ResponseAnswerOption;
use App\Services\PollService;
use Illuminate\Support\Str;

trait BuildsPolls
{
    protected function qd(QuestionType $type, string $text, array $options = [], array $extra = []): array
    {
        return array_merge([
            'id' => null, 'type' => $type, 'text' => $text, 'is_required' => true,
            'min_choices' => null, 'max_choices' => null, 'scale_max' => null,
            'options' => array_map(fn ($t) => ['id' => null, 'text' => $t], $options),
        ], $extra);
    }

    protected function makePoll(?array $questions = null, array $override = [], PollStatus $status = PollStatus::Published): Poll
    {
        $questions ??= [$this->qd(QuestionType::Single, 'Любимый цвет?', ['Красный', 'Синий', 'Зелёный'])];

        $poll = app(PollService::class)->create(array_merge([
            'title' => 'Опрос '.Str::random(6),
            'description' => 'Описание',
            'category_id' => Category::firstOrCreate(['title' => 'Образование'])->id,
            'starts_at' => null, 'ends_at' => null,
            'questions' => $questions,
        ], $override));

        if ($status !== PollStatus::Draft) {
            $poll->status = $status;
            $poll->save();
        }

        return $poll->fresh(['questions.options']);
    }

    /**
     * Создаёт прохождение. $answers: [позиция вопроса => значение], где для single/multiple
     * значение — индекс варианта (или массив индексов, с 0), для scale — число, для text — строка.
     */
    protected function addResponse(Poll $poll, array $answers = [], array $attrs = []): Response
    {
        $poll->loadMissing('questions.options');

        $response = new Response();
        $response->forceFill($attrs + [
            'poll_id' => $poll->id, 'ip' => '127.0.0.1', 'user_agent' => 'TestAgent',
            'form_issued_at' => now()->subMinute(), 'submitted_at' => now(), 'duration_seconds' => 60,
        ])->save();

        foreach ($poll->questions as $question) {
            $value = $answers[$question->position] ?? null;

            $answer = ResponseAnswer::create([
                'response_id' => $response->id,
                'question_id' => $question->id,
                'question_position' => $question->position,
                'question_type' => $question->type->value,
                'question_text' => $question->text,
                'number_value' => $question->type === QuestionType::Scale ? $value : null,
                'text_value' => $question->type === QuestionType::Text ? $value : null,
            ]);

            if ($question->type->hasOptions()) {
                foreach ((array) $value as $index) {
                    $option = $question->options[$index];
                    ResponseAnswerOption::create([
                        'response_answer_id' => $answer->id,
                        'option_id' => $option->id,
                        'option_text' => $option->text,
                    ]);
                }
            }
        }

        return $response->fresh();
    }
}