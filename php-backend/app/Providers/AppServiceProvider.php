<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $key = (string) config('app.key');
        $decodedKey = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        if (! is_string($decodedKey) || strlen($decodedKey) < 32) {
            throw new RuntimeException('APP_KEY must contain at least 32 bytes');
        }

        if (! config('database.connections.pgsql.url')) {
            throw new RuntimeException('DATABASE_URL is required');
        }

        $darajaEnv = config('services.daraja.environment');
        if (! in_array($darajaEnv, ['sandbox', 'production'], true)) {
            throw new RuntimeException("DARAJA_ENV must be 'sandbox' or 'production'");
        }
        if ($darajaEnv === 'production') {
            foreach (['consumer_key', 'consumer_secret', 'passkey'] as $key) {
                if (! config('services.daraja.'.$key)) {
                    $name = strtoupper('DARAJA_'.$key);
                    throw new RuntimeException("{$name} is required in production");
                }
            }
            if (config('services.daraja.short_code') === '174379') {
                throw new RuntimeException("DARAJA_SHORT_CODE '174379' is the sandbox short code");
            }
        }
    }
}
