<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/** Bearer-токен: 401 без токена/с отозванным, 429 после 60 запросов в минуту на токен. */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();

        $token = $plain
            ? ApiToken::where('token_hash', hash('sha256', $plain))->whereNull('revoked_at')->first()
            : null;

        if ($token === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        $key = 'api-stats:'.$token->id;

        if (RateLimiter::tooManyAttempts($key, 60)) {
            return response()->json(['message' => 'Too Many Attempts.'], 429, [
                'Retry-After' => RateLimiter::availableIn($key),
            ]);
        }

        RateLimiter::hit($key, 60);

        ApiToken::whereKey($token->id)->update(['last_used_at' => now()]);

        return $next($request);
    }
}