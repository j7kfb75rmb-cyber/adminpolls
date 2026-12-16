<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Response extends Model
{
    protected $fillable = [
        'poll_id', 'short_link_id', 'form_issue_id', 'ip', 'user_agent',
        'form_issued_at', 'submitted_at', 'duration_seconds', 'is_suspicious',
    ];
    // is_excluded не в fillable: только действие «исключить»

    protected function casts(): array
    {
        return [
            'form_issued_at' => 'datetime',
            'submitted_at' => 'datetime',
            'is_suspicious' => 'boolean',
            'is_excluded' => 'boolean',
        ];
    }

    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class)->withTrashed();
    }

    public function shortLink(): BelongsTo
    {
        return $this->belongsTo(ShortLink::class)->withTrashed();
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ResponseAnswer::class)->orderBy('question_position');
    }
}
