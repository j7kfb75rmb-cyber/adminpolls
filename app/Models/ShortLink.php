<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ShortLink extends Model
{
    use SoftDeletes;

    // code, password_hash и счётчики задаёт только сервер
    protected $fillable = ['poll_id', 'name', 'max_completions', 'expires_at', 'is_active'];

    protected $hidden = ['password_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'is_active' => 'boolean'];
    }

    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class)->withTrashed();
    }

    public function responses(): HasMany
    {
        return $this->hasMany(Response::class);
    }

    public function url(): string
    {
        return url('/'.$this->code);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lte(now());
    }

    public function isLimitReached(): bool
    {
        return $this->max_completions !== null && $this->completions_count >= $this->max_completions;
    }

    public function remaining(): ?int
    {
        return $this->max_completions === null ? null : max(0, $this->max_completions - $this->completions_count);
    }

    /** Конверсия в % с одним знаком; null при 0 переходов. */
    public function conversion(): ?float
    {
        return $this->views_count > 0 ? round($this->completions_count / $this->views_count * 100, 1) : null;
    }

    public function statusLabel(): string
    {
        return match (true) {
            ! $this->is_active => 'неактивна',
            $this->isExpired() => 'истёк срок',
            $this->isLimitReached() => 'лимит исчерпан',
            default => 'активна',
        };
    }
}