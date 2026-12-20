<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class SessionCache
{
    /** @var array<string, array{expires_at: int, user: array<string, mixed>}> */
    private static array $memory = [];

    /** @param array<string, mixed> $user */
    public static function remember(string $token, array $user, int $ttl): void
    {
        $key = hash('sha256', $token);
        self::$memory[$key] = ['expires_at' => time() + min(5, $ttl), 'user' => $user];
        if (count(self::$memory) > 10000) {
            self::$memory = array_slice(self::$memory, -10000, null, true);
        }
    }

    /** @return array<string, mixed>|null */
    public static function recall(string $token): ?array
    {
        $key = hash('sha256', $token);
        $entry = self::$memory[$key] ?? null;
        if ($entry === null) {
            return null;
        }
        if ($entry['expires_at'] <= time()) {
            unset(self::$memory[$key]);

            return null;
        }

        return $entry['user'];
    }

    public static function forgetToken(string $token): void
    {
        unset(self::$memory[hash('sha256', $token)]);
        try {
            Redis::connection()->del('sess:'.hash('sha256', $token));
        } catch (Throwable) {
            // The five-second per-worker TTL bounds stale claims during Redis outages.
        }
    }

    public static function forgetUser(int|string $userId): void
    {
        DB::table('user_sessions')->where('user_id', $userId)->select('token')->orderBy('token')->chunk(500, static function ($sessions): void {
            $keys = [];
            foreach ($sessions as $session) {
                $token = (string) $session->token;
                unset(self::$memory[hash('sha256', $token)]);
                $keys[] = 'sess:'.hash('sha256', $token);
            }
            if ($keys !== []) {
                try {
                    Redis::connection()->del(...$keys);
                } catch (Throwable) {
                    // Redis misses expire from each worker's bounded local cache in five seconds.
                }
            }
        });
    }
}
