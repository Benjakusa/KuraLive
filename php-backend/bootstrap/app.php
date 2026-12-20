<?php

use App\Http\Middleware\ApiHeaders;
use App\Http\Middleware\ApiJsonNormalizer;
use App\Http\Middleware\AuthenticateSession;
use App\Http\Middleware\AuthThrottle;
use App\Http\Middleware\RequestId;
use App\Http\Middleware\RequestSizeLimit;
use App\Http\Middleware\RequireRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: null,
        then: static function (): void {
            require __DIR__.'/../routes/web.php';
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $proxies = array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '')))));
        if ($proxies !== []) {
            $middleware->trustProxies(at: $proxies);
        }
        $middleware->append(RequestId::class);
        $middleware->append(ApiHeaders::class);
        $middleware->append(RequestSizeLimit::class);
        $middleware->append(ApiJsonNormalizer::class);
        $middleware->alias([
            'auth.session' => AuthenticateSession::class,
            'auth.throttle' => AuthThrottle::class,
            'role' => RequireRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => true,
        );

        $exceptions->render(function (Throwable $exception, Request $request) {
            $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
            $messages = [
                400 => 'Bad request',
                401 => 'Unauthorized',
                403 => 'Forbidden',
                404 => 'Not found',
                405 => 'Method not allowed',
                413 => 'Request entity too large',
                429 => 'Rate limit exceeded',
            ];
            $body = ['error' => $status >= 500 ? 'Internal server error' : ($messages[$status] ?? 'Request failed')];
            if ($status === 429) {
                $headers = $exception->getHeaders();
                $body['retry_after'] = (string) ($headers['Retry-After'] ?? '60');
            }
            if ($status >= 500) {
                report($exception);
            }

            return response()->json($body, $status);
        });
    })->create();
