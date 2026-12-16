<?php

use App\Http\Controllers\Api\PollStatsController;
use Illuminate\Support\Facades\Route;

Route::get('polls/{poll}/stats', [PollStatsController::class, 'show'])
    ->where('poll', '[0-9]+')
    ->middleware('api.token')
    ->name('api.polls.stats');