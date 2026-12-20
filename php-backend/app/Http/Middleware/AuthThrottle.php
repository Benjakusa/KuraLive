<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuthThrottle
{
    public function handle(Request $request, Closure $next, string $kind): Response
    {
        if (config('app.rate_limit_disabled')) {
            return $next($request);
        }

        $email = mb_strtolower(trim((string) $request->input('email', '')));
        $rules = match ($kind) {
            'signup' => [['signup:'.$request->ip(), 5, 60]],
            'login' => [
                ['login:'.$request->ip().':'.hash('sha256', $email), 10, 60],
                ['login-ip:'.$request->ip(), 3_000, 60],
            ],
            'forgot-password' => [['forgot:'.$request->ip().':'.hash('sha256', $email), 3, 60]],
            'reset-password' => [['reset:'.$request->ip().':'.hash('sha256', (string) $request->input('token', '')), 5, 60]],
            'public-poll' => [['public-poll:'.$request->ip().':'.hash('sha256', (string) $request->route('shareToken')), 60, 60]],
            'public-vote' => [['public-vote:'.$request->ip().':'.hash('sha256', (string) $request->route('shareToken')), 20, 60]],
            'default' => [
                ['api:'.(string) ($request->attributes->get('current_user')['id'] ?? $request->ip()), 5_000, 3_600],
                ['api-ip:'.$request->ip(), 3_000, 60],
            ],
            default => [],
        };

        try {
            foreach ($rules as [$key, $limit]) {
                if (RateLimiter::tooManyAttempts($key, $limit)) {
                    $retryAfter = RateLimiter::availableIn($key);

                    return response()->json([
                        'error' => 'Rate limit exceeded',
                        'retry_after' => (string) $retryAfter,
                    ], 429, ['Retry-After' => (string) $retryAfter]);
                }
            }
            foreach ($rules as [$key, $limit, $decaySeconds]) {
                RateLimiter::hit($key, $decaySeconds);
            }
        } catch (Throwable) {
            if (in_array($kind, ['login', 'forgot-password', 'reset-password'], true)) {
                return response()->json(['error' => 'Service temporarily unavailable'], 503, ['Retry-After' => '1']);
            }

            return $next($request);
        }

        return $next($request);
    }
}
