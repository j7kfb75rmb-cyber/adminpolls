<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('short_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained()->cascadeOnDelete();
            // _bin: в алфавите есть и «A», и «a» — они РАЗНЫЕ коды
            $table->string('code', 7)->collation('utf8mb4_bin')->unique();
            $table->string('name', 64);
            $table->unsignedInteger('max_completions')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('password_hash')->nullable();        // доп. функция B
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('completions_count')->default(0);
            // soft delete: код удалённой ссылки не выдаётся повторно
            $table->softDeletes();
            $table->timestamps();

            $table->index(['poll_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('short_links');
    }
};
