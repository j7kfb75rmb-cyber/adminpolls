<?php

namespace App\Observers;

use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Единый наблюдатель моделей: создание, изменение (только изменившиеся поля), удаление. */
class AuditObserver
{
    private const SKIP = ['created_at', 'updated_at', 'last_used_at', 'remember_token'];

    public function __construct(private readonly AuditLogger $logger)
    {
    }

    public function created(Model $model): void
    {
        $this->logger->record('created', $this->type($model), $model->getKey(), null, $this->visible($model, $model->getAttributes()));
    }

    public function updated(Model $model): void
    {
        $changes = $this->visible($model, $model->getChanges());

        if ($changes === []) {
            return;
        }

        $old = $this->visible($model, array_intersect_key($model->getOriginal(), $changes));

        $this->logger->record('updated', $this->type($model), $model->getKey(), $old, $changes);
    }

    public function deleted(Model $model): void
    {
        $this->logger->record('deleted', $this->type($model), $model->getKey(), $this->visible($model, $model->getAttributes()), null);
    }

    private function type(Model $model): string
    {
        return Str::snake(class_basename($model));
    }

    /** Хеши паролей и токенов (hidden) и служебные поля в журнал не попадают. */
    private function visible(Model $model, array $attributes): array
    {
        return array_diff_key($attributes, array_flip(array_merge(self::SKIP, $model->getHidden())));
    }
}