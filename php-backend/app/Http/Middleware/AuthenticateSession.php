<?php

namespace App\Http\Middleware;

use App\Services\SessionCache;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuthenticateSession
{
    /**
     * @var list<string>
     */
    private const SAFE_COLUMNS = [
        'u.id',
        'u.email',
        'u.name',
        'u.role',
        'u.status',
        'u.station_id',
        'u.permissions',
        'u.submission_status',
        'u.manager_id',
        'u.force_password_reset',
        'u.created_at',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true) && ! $this->validOrigin($request)) {
            return response()->json(['error' => 'CSRF validation failed'], 403);
        }

        $authorizationHeader = $request->header('Authorization');
        $authorization = is_string($authorizationHeader) ? $authorizationHeader : '';
        $cookieHeader = $request->cookie('auth_token');
        $cookieToken = is_string($cookieHeader) ? $cookieHeader : '';
        $token = str_starts_with($authorization, 'Bearer ')
            ? substr($authorization, 7)
            : $cookieToken;

        if ($token === '') {
            return response()->json(['error' => 'No authorization token'], 401);
        }

        try {
            $user = $this->cachedUser($token);
        } catch (Throwable) {
            $session = $this->databaseUser($token);
            $user = $session['user'] ?? null;
        }

        if (! is_array($user)) {
            return response()->json(['error' => 'Invalid or expired token'], 401);
        }

        $request->attributes->set('current_user', $user);
        $request->attributes->set('auth_token', $token);
        $request->setUserResolver(static fn (): array => $user);

        return $next($request);
    }

    /** @return array<string, mixed>|null */
    private function cachedUser(string $token): ?array
    {
        $cacheKey = 'sess:'.hash('sha256', $token);
        $memoryUser = SessionCache::recall($token);
        if ($memoryUser !== null) {
            return $memoryUser;
        }

        try {
            $cached = Redis::connection()->get($cacheKey);
            if (is_string($cached)) {
                $value = json_decode($cached, true);
                if (is_array($value) && is_string($value['expires_at'] ?? null) && is_array($value['user'] ?? null) && strtotime($value['expires_at']) > time()) {
                    SessionCache::remember($token, $value['user'], max(1, strtotime($value['expires_at']) - time()));

                    return $value['user'];
                }
            }
        } catch (Throwable $exception) {
            throw $exception;
        }

        $row = $this->databaseUser($token);
        if ($row !== null) {
            $expiresAt = strtotime((string) $row['expires_at']);
            $ttl = max(1, min((int) config('app.session_cache_ttl'), $expiresAt - time()));
            Redis::connection()->setex($cacheKey, $ttl, json_encode([
                'user' => $row['user'],
                'expires_at' => $row['expires_at'],
            ], JSON_THROW_ON_ERROR));
            SessionCache::remember($token, $row['user'], $ttl);
        }

        return $row['user'] ?? null;
    }

    /**
     * @return array{user: array<string, mixed>, expires_at: string}|null
     */
    private function databaseUser(string $token): ?array
    {
        $query = DB::table('user_sessions as s')
            ->join('users as u', 's.user_id', '=', 'u.id')
            ->where('s.token', $token)
            ->where('s.expires_at', '>', now())
            ->select([...self::SAFE_COLUMNS, 's.expires_at']);

        $row = (array) ($query->first() ?? []);
        if ($row === []) {
            return null;
        }

        $expiresAt = $row['expires_at'];
        unset($row['expires_at']);

        return ['user' => $row, 'expires_at' => (string) $expiresAt];
    }

    private function validOrigin(Request $request): bool
    {
        $originHeader = $request->header('Origin');
        $refererHeader = $request->header('Referer');
        $origin = is_string($originHeader) ? $originHeader : '';
        $referer = is_string($refererHeader) ? $refererHeader : '';
        if ($origin === '' && $referer === '') {
            return false;
        }

        $allowed = array_values(array_filter([
            rtrim((string) config('app.frontend_url'), '/'),
            ...config('app.allowed_origins', []),
        ], static fn (mixed $value): bool => is_string($value) && $value !== ''));

        foreach ([$origin, $referer] as $candidate) {
            if ($candidate === '') {
                continue;
            }

            if (! $this->originAllowed($candidate, $allowed)) {
                return false;
            }
        }

        return true;
    }

    /** @param list<string> $allowed */
    private function originAllowed(string $candidate, array $allowed): bool
    {
        $actual = parse_url($candidate);
        if (! is_array($actual) || ! isset($actual['scheme'], $actual['host'])) {
            return false;
        }

        foreach ($allowed as $value) {
            $expected = parse_url($value);
            if (! is_array($expected) || ! isset($expected['scheme'], $expected['host'])) {
                continue;
            }
            $actualScheme = strtolower($actual['scheme']);
            $expectedScheme = strtolower($expected['scheme']);
            $actualPort = $actual['port'] ?? ($actualScheme === 'https' ? 443 : 80);
            $expectedPort = $expected['port'] ?? ($expectedScheme === 'https' ? 443 : 80);
            if ($actualScheme === $expectedScheme
                && strtolower($actual['host']) === strtolower($expected['host'])
                && $actualPort === $expectedPort) {
                return true;
            }
        }

        return false;
    }
}
