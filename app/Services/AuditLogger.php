<?php

namespace App\Services;

use App\Models\AuditLog;

class AuditLogger
{
    /** Записывает действие авторизованного пользователя админ-панели. Без пользователя (публичная часть, консоль) не пишет. */
    public function record(string $action, string $entityType, ?int $entityId, ?array $old, ?array $new): void
    {
        $user = auth()->user();

        if ($user === null) {
            return;
        }

        AuditLog::create([
            'user_id' => $user->id,
            'user_login' => $user->login,
            'ip' => request()->ip(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
        ]);
    }
}