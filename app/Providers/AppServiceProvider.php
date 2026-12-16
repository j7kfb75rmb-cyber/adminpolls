<?php

namespace App\Providers;

use App\Models\ApiToken;
use App\Models\Category;
use App\Models\Poll;
use App\Models\Response;
use App\Models\ShortLink;
use App\Observers\AuditObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        // не более 10 отправок в минуту с одного IP по всем опросам
        RateLimiter::for('poll-submit', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // журнал действий подключается централизованно, а не в контроллерах
        foreach ([Category::class, Poll::class, ShortLink::class, Response::class, ApiToken::class] as $model) {
            $model::observe(AuditObserver::class);
        }
    }
}