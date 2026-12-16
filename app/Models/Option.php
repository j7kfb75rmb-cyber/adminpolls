<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Option extends Model
{
    protected $fillable = ['text', 'position'];

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
