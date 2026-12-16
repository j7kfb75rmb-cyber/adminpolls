<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Выданные формы: момент выдачи фиксирует сервер + одноразовый токен
        Schema::create('form_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained()->cascadeOnDelete();
            $table->foreignId('short_link_id')->constrained()->cascadeOnDelete();
            $table->char('token', 40)->unique();
            $table->dateTime('issued_at');
            $table->dateTime('used_at')->nullable();
        });

        Schema::create('responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained()->cascadeOnDelete();
            // ссылка физически не удаляется (soft delete), SET NULL — страховка
            $table->foreignId('short_link_id')->nullable()->constrained()->nullOnDelete();
            // повторная отправка той же формы → нарушение unique
            $table->foreignId('form_issue_id')->nullable()->unique()
                ->constrained('form_issues')->nullOnDelete();
            $table->string('ip', 45);
            $table->string('user_agent', 1024)->nullable();
            $table->dateTime('form_issued_at');
            $table->dateTime('submitted_at');          // UTC
            $table->unsignedInteger('duration_seconds');
            $table->boolean('is_suspicious')->default(false);
            $table->boolean('is_excluded')->default(false);
            $table->timestamps();

            $table->index(['poll_id', 'is_excluded', 'submitted_at']);
            $table->index(['short_link_id', 'is_excluded']);
        });

        Schema::create('response_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('response_id')->constrained()->cascadeOnDelete();
            // вопрос может быть изменён/удалён, снимок остаётся в question_text
            $table->foreignId('question_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('question_position');
            $table->string('question_type', 16);
            $table->string('question_text');                // снимок на момент прохождения
            $table->unsignedTinyInteger('number_value')->nullable();   // scale
            $table->text('text_value')->nullable();                    // text
            $table->timestamps();

            $table->unique(['response_id', 'question_id']);
            $table->index('question_id');
        });

        Schema::create('response_answer_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('response_answer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('option_id')->nullable()->constrained()->nullOnDelete();
            $table->string('option_text', 128);             // снимок на момент прохождения

            $table->index('option_id');
            $table->index('response_answer_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('response_answer_options');
        Schema::dropIfExists('response_answers');
        Schema::dropIfExists('responses');
        Schema::dropIfExists('form_issues');
    }
};
