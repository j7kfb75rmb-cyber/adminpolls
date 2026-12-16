<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ResponseAnswer extends Model
{
    protected $fillable = [
        'response_id', 'question_id', 'question_position', 'question_type',
        'question_text', 'number_value', 'text_value',
    ];

    public function response(): BelongsTo
    {
        return $this->belongsTo(Response::class);
    }

    public function selectedOptions(): HasMany
    {
        return $this->hasMany(ResponseAnswerOption::class);
    }

    /** Ответ в том виде, как его дал пользователь (тексты вариантов — снимок на момент прохождения). */
    public function displayValue(string $empty = '—'): string
    {
        $value = match ($this->question_type) {
            'single', 'multiple' => $this->selectedOptions->pluck('option_text')->implode(' | '),
            'scale' => (string) $this->number_value,
            default => (string) $this->text_value,
        };

        return $value === '' ? $empty : $value;
    }
}