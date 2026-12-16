<?php

namespace App\Services;

use App\Enums\QuestionType;
use App\Models\FormIssue;
use App\Models\Response;
use App\Models\ResponseAnswer;
use App\Models\ResponseAnswerOption;
use App\Models\ShortLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ResponseSubmitter
{
    public function __construct(
        private readonly PublicPollService $access,
        private readonly AnswerValidator $validator,
    ) {
    }

    /** Выдача формы: момент выдачи фиксирует сервер. Повторный показ после ошибки сохраняет токен. */
    public function issue(ShortLink $link, ?string $reuseToken): FormIssue
    {
        if ($reuseToken !== null) {
            $existing = FormIssue::where('token', $reuseToken)
                ->where('short_link_id', $link->id)->whereNull('used_at')->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        return FormIssue::create([
            'poll_id' => $link->poll_id,
            'short_link_id' => $link->id,
            'token' => Str::random(40),
            'issued_at' => now(),
        ]);
    }

    /**
     * Проверка лимита и сохранение — одна транзакция с блокировкой строки ссылки:
     * две одновременные отправки при лимите 1 не сохранятся обе.
     */
    public function submit(int $linkId, array $answers, ?string $token, string $ip, ?string $userAgent): Response
    {
        return DB::transaction(function () use ($linkId, $answers, $token, $ip, $userAgent) {
            $link = ShortLink::withTrashed()->whereKey($linkId)->lockForUpdate()->firstOrFail();

            $this->access->assertAccessible($link);   // повторно, уже под блокировкой

            $issue = $token === null ? null
                : FormIssue::where('token', $token)->where('short_link_id', $link->id)->lockForUpdate()->first();

            if ($issue === null) {
                throw ValidationException::withMessages([
                    '_form_token' => 'Форма устарела. Обновите страницу и заполните её заново.',
                ]);
            }

            if ($issue->used_at !== null) {
                // повторная отправка той же формы: новой записи нет
                return Response::where('form_issue_id', $issue->id)->firstOrFail();
            }

            $poll = $link->poll;
            $values = $this->validator->validate($poll, $answers);
            $questions = $poll->questions()->with('options')->get();

            $now = now();
            $duration = max(0, $now->timestamp - $issue->issued_at->timestamp);
            $threshold = config('polls.suspicious_seconds_per_question') * $questions->count();

            $response = Response::create([
                'poll_id' => $poll->id,
                'short_link_id' => $link->id,
                'form_issue_id' => $issue->id,
                'ip' => $ip,
                'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 1024),
                'form_issued_at' => $issue->issued_at,
                'submitted_at' => $now,
                'duration_seconds' => $duration,
                'is_suspicious' => $duration < $threshold,
            ]);

            // строка на каждый вопрос: тексты вопроса и вариантов фиксируются «как видел пользователь»
            foreach ($questions as $question) {
                $value = $values[$question->id] ?? null;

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
                    foreach ((array) $value as $optionId) {
                        ResponseAnswerOption::create([
                            'response_answer_id' => $answer->id,
                            'option_id' => $optionId,
                            'option_text' => $question->options->firstWhere('id', $optionId)->text,
                        ]);
                    }
                }
            }

            $issue->update(['used_at' => $now]);
            $link->increment('completions_count');

            return $response;
        });
    }
}