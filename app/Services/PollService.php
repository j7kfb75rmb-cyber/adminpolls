<?php

namespace App\Services;

use App\Enums\PollStatus;
use App\Enums\QuestionType;
use App\Exceptions\PollTransitionException;
use App\Models\Option;
use App\Models\Poll;
use App\Models\Question;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PollService
{
    public const MODE_FULL = 'full';       // черновик: можно всё
    public const MODE_LOCKED = 'locked';   // опубликован/закрыт, ответов нет
    public const MODE_TEXTS = 'texts';     // есть ответы: только тексты, заголовок, описание, период

    /*
     * Формат $data (его собирает PollRequest::payload()):
     * [title, description, category_id, starts_at, ends_at,
     *  questions => [[id, type(QuestionType), text, is_required, min_choices,
     *                 max_choices, scale_max, options => [[id, text]]]]]
     */

    /** Опрос со всеми вопросами и вариантами — одна транзакция. */
    public function create(array $data): Poll
    {
        return DB::transaction(function () use ($data) {
            $poll = new Poll(Arr::only($data, ['category_id', 'title', 'description', 'starts_at', 'ends_at']));
            $poll->status = PollStatus::Draft;   // новый опрос всегда черновик
            $poll->save();

            foreach (array_values($data['questions']) as $i => $question) {
                $this->createQuestion($poll, $question, $i + 1);
            }

            return $poll;
        });
    }

    /**
     * Режимы редактирования:
     *  - есть ответы           → заголовок, описание, период, тексты;
     *  - опубликован/закрыт    → + категория и порядок вопросов;
     *  - черновик              → всё.
     *
     * @throws ValidationException при попытке изменить запрещённое
     */
        public function update(Poll $poll, array $data): Poll
    {
        return DB::transaction(function () use ($poll, $data) {
            $poll = Poll::query()->lockForUpdate()->findOrFail($poll->id);
            $poll->load('questions.options');
            $before = $this->structureSnapshot($poll);

            $mode = $this->editMode($poll);
            $hasResponses = $mode === self::MODE_TEXTS;
            $structureLocked = $mode !== self::MODE_FULL;

            if ($structureLocked) {
                $this->guardLockedStructure($poll, $data, $hasResponses);
            }

            $poll->fill(Arr::only($data, ['title', 'description', 'starts_at', 'ends_at']));
            if (! $hasResponses) {
                $poll->category_id = $data['category_id'];
            }
            $poll->save();

            if ($structureLocked) {
                $this->applyLockedUpdate($poll, $data, $hasResponses);
            } else {
                $this->syncDraftStructure($poll, $data['questions']);
            }

            $this->logStructureChange($poll, $before);

            return $poll;
        });
    }

    private function structureSnapshot(Poll $poll): array
    {
        return Question::with('options')->where('poll_id', $poll->id)->orderBy('position')->get()
            ->mapWithKeys(fn ($q) => [$q->id => [
                'type' => $q->type->value,
                'text' => $q->text,
                'required' => (bool) $q->is_required,
                'position' => $q->position,
                'options' => $q->options->pluck('text')->all(),
            ]])->all();
    }

    /** Изменения вопросов и вариантов пишутся в журнал одной записью: только изменившиеся вопросы. */
    private function logStructureChange(Poll $poll, array $before): void
    {
        $after = $this->structureSnapshot($poll);
        $old = [];
        $new = [];

        foreach ($before + $after as $id => $_) {
            $b = $before[$id] ?? null;
            $a = $after[$id] ?? null;

            if ($b === $a) {
                continue;
            }
            if ($b !== null) {
                $old[$id] = $b;
            }
            if ($a !== null) {
                $new[$id] = $a;
            }
        }

        if ($old !== [] || $new !== []) {
            app(AuditLogger::class)->record('updated', 'poll_questions', $poll->id, $old, $new);
        }
    }

    /** Что разрешено менять в опросе сейчас (по таблице правил из задания). */
    public function editMode(Poll $poll): string
    {
        if ($poll->responses()->exists()) {
            return self::MODE_TEXTS;
        }

        return $poll->status === PollStatus::Draft ? self::MODE_FULL : self::MODE_LOCKED;
    }

    public function delete(Poll $poll): void
    {
        $poll->delete();   // мягкое удаление
    }

    /** Копия — новый черновик; ссылки и ответы не копируются. */
    public function copy(Poll $poll): Poll
    {
        return DB::transaction(function () use ($poll) {
            $poll->load('questions.options');

            $copy = new Poll([
                'category_id' => $poll->category_id,
                'title' => $this->copyTitle($poll->title),
                'description' => $poll->description,
                'starts_at' => $poll->starts_at,
                'ends_at' => $poll->ends_at,
            ]);
            $copy->status = PollStatus::Draft;
            $copy->save();

            foreach ($poll->questions as $question) {
                $this->createQuestion($copy, [
                    'type' => $question->type,
                    'text' => $question->text,
                    'is_required' => $question->is_required,
                    'min_choices' => $question->min_choices,
                    'max_choices' => $question->max_choices,
                    'scale_max' => $question->scale_max,
                    'options' => $question->options->map(fn ($o) => ['text' => $o->text])->all(),
                ], $question->position);
            }

            return $copy;
        });
    }

    // ---------------------------------------------------------------- статусы

    /** черновик → опубликован */
    public function publish(Poll $poll): Poll
    {
        if ($poll->status !== PollStatus::Draft) {
            throw new PollTransitionException('Опубликовать можно только черновик.');
        }

        return $this->setPublished($poll);
    }

    /** закрыт → опубликован (если дата окончания не задана или ещё не наступила) */
    public function reopen(Poll $poll): Poll
    {
        if ($poll->status !== PollStatus::Closed) {
            throw new PollTransitionException('Снова опубликовать можно только закрытый опрос.');
        }

        if ($poll->ends_at !== null && $poll->ends_at->lte(now())) {
            throw new PollTransitionException('Нельзя снова опубликовать опрос: дата окончания уже наступила.');
        }

        return $this->setPublished($poll);
    }

    /** опубликован → закрыт */
    public function close(Poll $poll): Poll
    {
        if ($poll->status !== PollStatus::Published) {
            throw new PollTransitionException('Закрыть можно только опубликованный опрос.');
        }

        $poll->status = PollStatus::Closed;
        $poll->save();

        return $poll;
    }

    /** Список нарушений правил типа; пустой — опрос можно публиковать. */
    public function publishErrors(Poll $poll): array
    {
        $poll->load('questions.options');

        if ($poll->questions->isEmpty()) {
            return ['В опросе нет ни одного вопроса.'];
        }

        $errors = [];

        foreach ($poll->questions as $question) {
            $n = $question->position;
            $count = $question->options->count();

            switch ($question->type) {
                case QuestionType::Single:
                case QuestionType::Multiple:
                    if ($count < 2 || $count > 6) {
                        $errors[] = "Вопрос №{$n}: должно быть от 2 до 6 вариантов ответа.";
                    }
                    if ($question->type === QuestionType::Multiple) {
                        $min = $question->min_choices;
                        $max = $question->max_choices;
                        if ($min === null || $max === null || $min < 1 || $min > $max || $max > $count) {
                            $errors[] = "Вопрос №{$n}: некорректные границы выбора.";
                        }
                    }
                    break;
                case QuestionType::Scale:
                    if (! in_array($question->scale_max, [5, 10], true)) {
                        $errors[] = "Вопрос №{$n}: шкала должна быть от 1 до 5 или до 10.";
                    }
                    break;
                case QuestionType::Text:
                    break;
            }
        }

        return $errors;
    }

    private function setPublished(Poll $poll): Poll
    {
        $errors = $this->publishErrors($poll);

        if ($errors !== []) {
            throw new PollTransitionException('Нельзя опубликовать опрос. '.implode(' ', $errors));
        }

        $poll->status = PollStatus::Published;
        $poll->save();

        return $poll;
    }

    // ---------------------------------------------------------------- создание

    private function createQuestion(Poll $poll, array $q, int $position): Question
    {
        $question = $poll->questions()->create($this->questionAttributes($q) + ['position' => $position]);

        foreach (array_values($q['options'] ?? []) as $j => $option) {
            $question->options()->create(['text' => $option['text'], 'position' => $j + 1]);
        }

        return $question;
    }

    private function questionAttributes(array $q): array
    {
        return [
            'type' => $q['type'],
            'text' => $q['text'],
            'is_required' => $q['is_required'] ?? true,
            'min_choices' => $q['min_choices'] ?? null,
            'max_choices' => $q['max_choices'] ?? null,
            'scale_max' => $q['scale_max'] ?? null,
        ];
    }

    private function copyTitle(string $title): string
    {
        for ($n = 1; ; $n++) {
            $suffix = $n === 1 ? ' (копия)' : " (копия $n)";
            $candidate = mb_substr($title, 0, 255 - mb_strlen($suffix)).$suffix;

            if (! Poll::where('title', $candidate)->exists()) {
                return $candidate;
            }
        }
    }

    // ------------------------------------------- опубликован / есть ответы

    /** Сравнивает присланное с БД: любое запрещённое изменение → ошибка у нужного поля. */
    private function guardLockedStructure(Poll $poll, array $data, bool $hasResponses): void
    {
        $errors = [];
        $existing = $poll->questions->keyBy('id');
        $submittedIds = [];

        if ($hasResponses && (int) $data['category_id'] !== (int) $poll->category_id) {
            $errors['category_id'] = 'После получения ответов категорию менять нельзя.';
        }

        foreach ($data['questions'] as $i => $q) {
            if ($q['id'] === null) {
                $errors["questions.$i"] = 'В опубликованный опрос или опрос с ответами нельзя добавлять вопросы.';
                continue;
            }

            $current = $existing->get($q['id']);
            if ($current === null) {
                $errors["questions.$i"] = 'Вопрос не относится к этому опросу.';
                continue;
            }
            $submittedIds[] = $q['id'];

            if ($q['type'] !== $current->type) {
                $errors["questions.$i.type"] = 'Тип вопроса менять нельзя.';
            }
            if ($q['is_required'] !== (bool) $current->is_required) {
                $errors["questions.$i.is_required"] = 'Признак обязательности менять нельзя.';
            }
            foreach (['min_choices', 'max_choices', 'scale_max'] as $field) {
                if ($this->intOrNull($q[$field]) !== $this->intOrNull($current->{$field})) {
                    $errors["questions.$i.$field"] = 'Параметры вопроса менять нельзя.';
                }
            }

            $this->guardOptions($errors, $i, $q['options'], $current);
        }

        if (array_diff($existing->keys()->all(), $submittedIds) !== []) {
            $errors['questions'] = 'Нельзя удалять вопросы.';
        }

        // порядок вопросов после получения ответов менять нельзя
        if ($hasResponses && ! isset($errors['questions'])
            && $submittedIds !== $poll->questions->pluck('id')->all()) {
            $errors['questions'] = 'После получения ответов порядок вопросов менять нельзя.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function guardOptions(array &$errors, int $i, array $options, Question $current): void
    {
        $existing = $current->options->keyBy('id');
        $submitted = [];

        foreach ($options as $j => $option) {
            if ($option['id'] === null) {
                $errors["questions.$i.options.$j"] = 'Нельзя добавлять варианты ответа.';
            } elseif (! $existing->has($option['id'])) {
                $errors["questions.$i.options.$j"] = 'Вариант не относится к этому вопросу.';
            } else {
                $submitted[] = $option['id'];
            }
        }

        if (array_diff($existing->keys()->all(), $submitted) !== []) {
            $errors["questions.$i.options"] = 'Нельзя удалять варианты ответа.';
        }
    }

    private function applyLockedUpdate(Poll $poll, array $data, bool $hasResponses): void
    {
        $renames = [];

        foreach ($data['questions'] as $i => $q) {
            $question = $poll->questions->firstWhere('id', $q['id']);

            $question->update(['text' => $q['text']] + ($hasResponses ? [] : ['position' => $i + 1]));

            foreach ($q['options'] as $o) {
                $option = $question->options->firstWhere('id', $o['id']);
                if ($option->text !== $o['text']) {
                    $renames[$option->id] = $o['text'];
                }
            }
        }

        $this->renameOptions($renames);
    }

    // ---------------------------------------------------------------- черновик

    private function syncDraftStructure(Poll $poll, array $questions): void
    {
        $existing = $poll->questions->keyBy('id');
        $keep = [];

        foreach ($questions as $i => $q) {
            $attributes = $this->questionAttributes($q) + ['position' => $i + 1];

            if ($q['id'] === null) {
                $question = $poll->questions()->create($attributes);
                $currentOptions = new Collection();
            } else {
                $question = $existing->get($q['id']);
                if ($question === null) {
                    throw ValidationException::withMessages(["questions.$i" => 'Вопрос не относится к этому опросу.']);
                }
                $question->update($attributes);
                $currentOptions = $question->options;
            }

            $this->syncOptions($question, $i, $q['options'], $currentOptions);
            $keep[] = $question->id;
        }

        Question::where('poll_id', $poll->id)->whereNotIn('id', $keep)->delete();
    }

    private function syncOptions(Question $question, int $i, array $options, Collection $current): void
    {
        $current = $current->keyBy('id');
        $keep = [];
        $renames = [];
        $new = [];

        foreach ($options as $j => $o) {
            if ($o['id'] === null) {
                $new[$j] = $o;
                continue;
            }

            $option = $current->get($o['id']);
            if ($option === null) {
                throw ValidationException::withMessages(["questions.$i.options.$j" => 'Вариант не относится к этому вопросу.']);
            }

            if ((int) $option->position !== $j + 1) {
                $option->update(['position' => $j + 1]);
            }
            if ($option->text !== $o['text']) {
                $renames[$option->id] = $o['text'];
            }
            $keep[] = $option->id;
        }

        // сначала удаляем лишние: освобождаются тексты под unique(question_id, text)
        Option::where('question_id', $question->id)->whereNotIn('id', $keep)->delete();

        $this->renameOptions($renames);

        foreach ($new as $j => $o) {
            $question->options()->create(['text' => $o['text'], 'position' => $j + 1]);
        }
    }

    /** Двухфазное переименование: обмен «A↔B» иначе нарушит unique(question_id, text). */
    private function renameOptions(array $renames): void
    {
        foreach ($renames as $id => $text) {
            Option::whereKey($id)->update(['text' => '~'.$id.'~'.Str::random(8)]);
        }

        foreach ($renames as $id => $text) {
            Option::whereKey($id)->update(['text' => $text]);
        }
    }

    private function intOrNull(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}