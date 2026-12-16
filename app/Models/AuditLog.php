<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id', 'user_login', 'ip', 'action',
        'entity_type', 'entity_id', 'old_values', 'new_values',
    ];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array', 'created_at' => 'datetime'];
    }

    // Журнал неизменяем средствами приложения
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log is immutable.'));
        static::deleting(fn () => throw new LogicException('Audit log is immutable.'));
    }
}
