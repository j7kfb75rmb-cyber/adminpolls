<?php

namespace App\Http\Requests\Admin;

use App\Enums\QuestionType;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Синтаксические правила опроса и его вопросов. Правила, зависящие от состояния
 * опроса (что можно менять после публикации/ответов), проверяет PollService.
 */
abstract class PollRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'title' => ['required', 'string', 'min:3', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', Rule::when($this->filled('starts_at'), ['after:starts_at'])],
            'questions' => ['required', 'array', 'min:1'],
            'questions.*' => ['array'],
            'questions.*.id' => ['nullable', 'integer'],
            'questions.*.type' => ['required', Rule::enum(QuestionType::class)],
            'questions.*.text' => ['required', 'string', 'min:3', 'max:255'],
            'questions.*.is_required' => ['sometimes', 'boolean'],
        ];

        $questions = $this->input('questions');

        foreach (is_array($questions) ? $questions : [] as $i => $question) {
            if (! is_array($question)) {
                continue;
            }

            $type = QuestionType::tryFrom((string) ($question['type'] ?? ''));

            if ($type?->hasOptions()) {
                $rules["questions.$i.options"] = ['required', 'array', 'min:2', 'max:6'];
                $rules["questions.$i.options.*"] = ['array'];
                $rules["questions.$i.options.*.id"] = ['nullable', 'integer'];
                $rules["questions.$i.options.*.text"] = ['required', 'string', 'max:128'];
            }

            if ($type === QuestionType::Multiple) {
                $count = $this->optionCount($question);
                $upper = 'max:'.(($count >= 2 && $count <= 6) ? $count : 6);

                $rules["questions.$i.min_choices"] = ['required', 'integer', 'min:1', $upper];
                $rules["questions.$i.max_choices"] = ['required', 'integer', "gte:questions.$i.min_choices", $upper];
            }

            if ($type === QuestionType::Scale) {
                $rules["questions.$i.scale_max"] = ['required', 'integer', 'in:5,10'];
            }
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        // варианты уникальны в пределах вопроса без учёта регистра
        $validator->after(function (Validator $v) {
            $questions = $this->input('questions');

            foreach (is_array($questions) ? $questions : [] as $i => $question) {
                $type = is_array($question) ? QuestionType::tryFrom((string) ($question['type'] ?? '')) : null;

                if (! $type?->hasOptions() || ! is_array($question['options'] ?? null)) {
                    continue;
                }

                $seen = [];
                foreach ($question['options'] as $j => $option) {
                    $text = is_array($option) && is_string($option['text'] ?? null)
                        ? mb_strtolower(trim($option['text']))
                        : '';

                    if ($text === '') {
                        continue;
                    }

                    if (isset($seen[$text])) {
                        $v->errors()->add("questions.$i.options.$j.text", 'Варианты ответа в одном вопросе не должны повторяться.');
                    }
                    $seen[$text] = true;
                }
            }
        });
    }

    /**
     * Чистые данные для сервиса. Поля, не относящиеся к типу вопроса,
     * отбрасываются явно (не полагаемся на то, что validated() их не вернёт).
     */
    public function payload(): array
    {
        $data = $this->validated();

        $questions = array_map(function (array $q) {
            $type = QuestionType::from($q['type']);

            return [
                'id' => isset($q['id']) ? (int) $q['id'] : null,
                'type' => $type,
                'text' => $q['text'],
                'is_required' => filter_var($q['is_required'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'min_choices' => $type === QuestionType::Multiple ? (int) $q['min_choices'] : null,
                'max_choices' => $type === QuestionType::Multiple ? (int) $q['max_choices'] : null,
                'scale_max' => $type === QuestionType::Scale ? (int) $q['scale_max'] : null,
                'options' => $type->hasOptions()
                    ? array_map(fn (array $o) => [
                        'id' => isset($o['id']) ? (int) $o['id'] : null,
                        'text' => $o['text'],
                    ], $this->sortedValues($q['options']))
                    : [],
            ];
        }, $this->sortedValues($data['questions']));

        return [
            'title' => $data['title'],
            'description' => $data['description'],
            'category_id' => (int) $data['category_id'],
            'starts_at' => $this->toUtc($data['starts_at'] ?? null),
            'ends_at' => $this->toUtc($data['ends_at'] ?? null),
            'questions' => $questions,
        ];
    }

    /**
     * Порядок берём из индексов формы (questions[0], questions[1], ...), а не из порядка
     * элементов массива: validated() его не гарантирует.
     */
    private function sortedValues(array $items): array
    {
        ksort($items, SORT_NUMERIC);

        return array_values($items);
    }

    /** Админ вводит время в часовом поясе варианта, в БД хранится UTC. */
    private function toUtc(?string $value): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value, config('polls.display_timezone'))->utc();
    }

    private function optionCount(array $question): int
    {
        return is_array($question['options'] ?? null) ? count($question['options']) : 0;
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Укажите заголовок опроса.',
            'title.min' => 'Заголовок должен содержать не менее :min символов.',
            'title.max' => 'Заголовок не должен быть длиннее :max символов.',
            'description.required' => 'Укажите описание опроса.',
            'description.max' => 'Описание не должно быть длиннее :max символов.',
            'category_id.required' => 'Выберите категорию.',
            'category_id.integer' => 'Выберите категорию.',
            'category_id.exists' => 'Выбранной категории не существует.',
            'starts_at.date' => 'Некорректная дата начала.',
            'ends_at.date' => 'Некорректная дата окончания.',
            'ends_at.after' => 'Дата окончания должна быть строго позже даты начала.',

            'questions.required' => 'Добавьте хотя бы один вопрос.',
            'questions.array' => 'Некорректный список вопросов.',
            'questions.min' => 'Добавьте хотя бы один вопрос.',
            'questions.*.type.required' => 'Выберите тип вопроса.',
            'questions.*.type.enum' => 'Недопустимый тип вопроса.',
            'questions.*.text.required' => 'Укажите текст вопроса.',
            'questions.*.text.min' => 'Текст вопроса должен содержать не менее :min символов.',
            'questions.*.text.max' => 'Текст вопроса не должен быть длиннее :max символов.',
            'questions.*.is_required.boolean' => 'Некорректное значение признака обязательности.',

            'questions.*.options.required' => 'Добавьте варианты ответа (от 2 до 6).',
            'questions.*.options.min' => 'Должно быть не менее 2 вариантов ответа.',
            'questions.*.options.max' => 'Должно быть не более 6 вариантов ответа.',
            'questions.*.options.*.text.required' => 'Укажите текст варианта.',
            'questions.*.options.*.text.max' => 'Вариант не должен быть длиннее :max символов.',

            'questions.*.min_choices.required' => 'Укажите минимальное число выбранных вариантов.',
            'questions.*.min_choices.integer' => 'Минимум должен быть целым числом.',
            'questions.*.min_choices.min' => 'Минимум не может быть меньше 1.',
            'questions.*.min_choices.max' => 'Минимум не может превышать число вариантов.',
            'questions.*.max_choices.required' => 'Укажите максимальное число выбранных вариантов.',
            'questions.*.max_choices.integer' => 'Максимум должен быть целым числом.',
            'questions.*.max_choices.gte' => 'Максимум не может быть меньше минимума.',
            'questions.*.max_choices.max' => 'Максимум не может превышать число вариантов.',
            'questions.*.scale_max.required' => 'Выберите размер шкалы (5 или 10).',
            'questions.*.scale_max.in' => 'Размер шкалы может быть только 5 или 10.',
        ];
    }
}