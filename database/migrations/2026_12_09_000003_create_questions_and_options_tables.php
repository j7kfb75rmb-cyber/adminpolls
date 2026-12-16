<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);                       // single|multiple|scale|text
            $table->string('text');
            $table->boolean('is_required')->default(true);
            $table->unsignedInteger('position');
            $table->unsignedTinyInteger('min_choices')->nullable();  // multiple
            $table->unsignedTinyInteger('max_choices')->nullable();  // multiple
            $table->unsignedTinyInteger('scale_max')->nullable();    // scale: 5 | 10
            $table->timestamps();

            $table->index(['poll_id', 'position']);
        });

        Schema::create('options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('text', 128);
            $table->unsignedInteger('position');
            $table->timestamps();

            // utf8mb4_unicode_ci регистронезависима → «Да» и «да» дубликаты
            $table->unique(['question_id', 'text']);
            $table->index(['question_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('options');
        Schema::dropIfExists('questions');
    }
};
