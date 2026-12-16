<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $fillable = ['title'];

    protected static function booted(): void
    {
        static::saving(function (Category $category) {
            $category->title = trim($category->title);
            $category->title_normalized = mb_strtolower($category->title);
        });
    }

    public function polls(): HasMany
    {
        return $this->hasMany(Poll::class);
    }
}
