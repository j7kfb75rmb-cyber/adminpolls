<?php

namespace App\Services;

use App\Enums\QuestionType;
use App\Models\Poll;
use App\Models\Question;
use Illuminate\Validation\ValidationException;

/** Серверная проверка ответов; не зависит от JavaScript. Ошибки: answers.{id вопроса}. */
class AnswerValidator
{
    /**
     * @return array<int, int|int[]|string> значения по id вопроса (пропущенные необязательные не включены)
     * @throws ValidationException
     */
    public function validate(Poll $poll, array $input): array
    {
        $questions = $poll->questions()->with('options')->get();
        $errors = [];
        $values = [];

        $unknown = array_diff(array_map('strval', array_keys($input)), $questions->pluck('id')->map(fn ($id) => (string) $id)->all());
        if ($unknown !== []) {
            $errors['answers'] = 'В ответе есть неизвестные вопросы.';
        }

        foreach ($questions as $question) {
            [$value, $error] = $this->check($question, $input[$question->id] ?? null);

            if ($error !== null) {
                $errors["answers.{$question->id}"] = $error;
            } elseif ($value !== null) {
                $values[$question->id] = $value;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $values;
    }

    /** @return array{0: mixed, 1: ?string} [значение, ошибка] */
    private function check(Question $q, mixed $raw): array
    {
        $empty = $raw === null || $raw === '' || $raw === [];

        switch ($q->type) {
            case QuestionType::Single:
                if ($empty) {
                    return [null, $q->is_required ? 'Выберите один вариант.' : null];
                }
                if (! $this->isId($raw) || ! $q->options->contains('id', (int) $raw)) {
                    return [null, 'Выбран недопустимый вариант.'];
                }

                return [(int) $raw, null];

            case QuestionType::Multiple:
                $range = "Выберите от {$q->min_choices} до {$q->max_choices} вариантов.";
                if ($empty) {
                    return [null, $q->is_required ? $range : null];
                }
                if (! is_array($raw)) {
                    return [null, 'Некорректный формат ответа.'];
                }
                $ids = [];
                foreach ($raw as $value) {
                    if (! $this->isId($value) || ! $q->options->contains('id', (int) $value)) {
                        return [null, 'Выбран недопустимый вариант.'];
                    }
                    $ids[] = (int) $value;
                }
                if (count($ids) !== count(array_unique($ids))) {
                    return [null, 'Варианты не должны повторяться.'];
                }
                if (count($ids) < $q->min_choices || count($ids) > $q->max_choices) {
                    return [null, $range];
                }

                return [$ids, null];

            case QuestionType::Scale:
                if ($empty) {
                    return [null, $q->is_required ? 'Выберите оценку.' : null];
                }
                if (! $this->isId($raw) || (int) $raw < 1 || (int) $raw > $q->scale_max) {
                    return [null, "Оценка должна быть от 1 до {$q->scale_max}."];
                }

                return [(int) $raw, null];

            case QuestionType::Text:
                if ($raw !== null && ! is_scalar($raw)) {
                    return [null, 'Некорректный формат ответа.'];
                }
                $text = trim((string) $raw);
                if ($text === '') {
                    return [null, $q->is_required ? 'Введите ответ.' : null];
                }
                if (mb_strlen($text) > 500) {
                    return [null, 'Ответ не должен быть длиннее 500 символов.'];
                }

                return [$text, null];
        }

        return [null, null];
    }

    private function isId(mixed $value): bool
    {
        return is_scalar($value) && ctype_digit((string) $value);
    }
}