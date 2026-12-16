<?php

use App\Http\Controllers\Admin\ApiTokenController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LoginController;
use App\Http\Controllers\Admin\PollController;
use App\Http\Controllers\Admin\ResponseController;
use App\Http\Controllers\Admin\ShortLinkController;
use App\Http\Controllers\Admin\StatsController;
use App\Http\Controllers\PublicPollController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [LoginController::class, 'show'])->name('login');
        Route::post('login', [LoginController::class, 'store'])->name('login.store');
    });

    Route::middleware('auth')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

        Route::resource('categories', CategoryController::class)->except('show');

        Route::get('polls/trashed', [PollController::class, 'trashed'])->name('polls.trashed');
        Route::resource('polls', PollController::class)->except('show');
        Route::post('polls/{poll}/copy', [PollController::class, 'copy'])->name('polls.copy');
        Route::post('polls/{poll}/publish', [PollController::class, 'publish'])->name('polls.publish');
        Route::post('polls/{poll}/close', [PollController::class, 'close'])->name('polls.close');
        Route::post('polls/{poll}/reopen', [PollController::class, 'reopen'])->name('polls.reopen');

        Route::get('polls/{poll}/links', [ShortLinkController::class, 'index'])->name('polls.links.index');
        Route::post('polls/{poll}/links', [ShortLinkController::class, 'store'])->name('polls.links.store');
        Route::post('links/{link}/toggle', [ShortLinkController::class, 'toggle'])->name('links.toggle');
        Route::delete('links/{link}', [ShortLinkController::class, 'destroy'])->name('links.destroy');

        // ответы и статистика доступны и у удалённых опросов (только просмотр)
        Route::get('polls/{poll}/responses', [ResponseController::class, 'index'])->name('polls.responses.index')->withTrashed();
        Route::get('polls/{poll}/responses/export', [ResponseController::class, 'export'])->name('polls.responses.export')->withTrashed();
        Route::post('responses/{response}/exclude', [ResponseController::class, 'toggleExclude'])->name('responses.exclude');
        Route::get('polls/{poll}/stats', [StatsController::class, 'show'])->name('polls.stats')->withTrashed();

        Route::get('audit', [AuditController::class, 'index'])->name('audit.index');

        Route::get('api-tokens', [ApiTokenController::class, 'index'])->name('api-tokens.index');
        Route::post('api-tokens', [ApiTokenController::class, 'store'])->name('api-tokens.store');
        Route::post('api-tokens/{apiToken}/revoke', [ApiTokenController::class, 'revoke'])->name('api-tokens.revoke');
    });
});

// Публичные маршруты: строго ПОСЛЕДНИМИ и вне группы admin.
Route::get('{code}', [PublicPollController::class, 'show'])
    ->where('code', '[A-Za-z0-9]+')->name('public.poll.show');

Route::post('{code}', [PublicPollController::class, 'submit'])
    ->where('code', '[A-Za-z0-9]+')->middleware('throttle:poll-submit')->name('public.poll.submit');