<?php

namespace App\Support;

use App\Enums\QuestionType;
use App\Models\Poll;

/**
 * Готовит начальное состояние динамической формы для JavaScript:
 * из введённых ранее данных (после ошибки валидации), из БД (редактирование)
 * или пустой вопрос (создание).
 */
class PollForm
{
    public static function questions(?Poll $poll): array
    {
        $old = old('questions');

        if (is_array($old) && $old !== []) {
            $old = array_filter($old, 'is_array');
            ksort($old, SORT_NUMERIC);

            return array_values(array_map([self::class, 'fromInput'], $old));
        }

        if ($poll !== null) {
            return $poll->questions->map(fn ($q) => [
                'id' => $q->id,
                'type' => $q->type->value,
                'text' => $q->text,
                'is_required' => (bool) $q->is_required,
                'min_choices' => $q->min_choices ?? '',
                'max_choices' => $q->max_choices ?? '',
                'scale_max' => $q->scale_max ?? '5',
                'options' => $q->options->map(fn ($o) => ['id' => $o->id, 'text' => $o->text])->all(),
            ])->all();
        }

        return [self::blank()];
    }

    /**
     * JSON для <script type="application/json">. HEX_TAG/HEX_AMP защищают от XSS:
     * текст вопроса «</script><script>…» не сможет закрыть тег.
     */
    public static function json(string $mode, array $questions, array $errors): string
    {
        $errors = array_filter($errors, fn ($key) => str_starts_with($key, 'questions'), ARRAY_FILTER_USE_KEY);

        return json_encode(
            ['mode' => $mode, 'questions' => $questions, 'errors' => (object) $errors],
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR
        );
    }

    private static function blank(): array
    {
        return [
            'id' => null, 'type' => 'single', 'text' => '', 'is_required' => true,
            'min_choices' => '', 'max_choices' => '', 'scale_max' => '5',
            'options' => [['id' => null, 'text' => ''], ['id' => null, 'text' => '']],
        ];
    }

    private static function fromInput(array $q): array
    {
        $options = is_array($q['options'] ?? null) ? array_filter($q['options'], 'is_array') : [];
        ksort($options, SORT_NUMERIC);

        $type = is_string($q['type'] ?? null) ? QuestionType::tryFrom($q['type']) : null;

        return [
            'id' => isset($q['id']) && $q['id'] !== '' ? (int) $q['id'] : null,
            'type' => ($type ?? QuestionType::Single)->value,
            'text' => is_string($q['text'] ?? null) ? $q['text'] : '',
            'is_required' => filter_var($q['is_required'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'min_choices' => self::scalar($q['min_choices'] ?? null),
            'max_choices' => self::scalar($q['max_choices'] ?? null),
            'scale_max' => self::scalar($q['scale_max'] ?? '5'),
            'options' => array_values(array_map(fn ($o) => [
                'id' => isset($o['id']) && $o['id'] !== '' ? (int) $o['id'] : null,
                'text' => is_string($o['text'] ?? null) ? $o['text'] : '',
            ], $options)),
        ];
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}