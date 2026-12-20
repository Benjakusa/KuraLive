<?php

namespace App\Support;

class WerkzeugHash
{
    public static function verify(string $password, string $stored): bool
    {
        $parts = explode('$', $stored);
        if (count($parts) !== 3) {
            return false;
        }

        [$method, $salt, $digest] = $parts;
        if (str_starts_with($method, 'pbkdf2:sha256:')) {
            $iterations = (int) substr($method, strlen('pbkdf2:sha256:'));
            if ($iterations < 1 || $iterations > 10_000_000 || ! ctype_xdigit($digest)) {
                return false;
            }
            $actual = hash_pbkdf2('sha256', $password, $salt, $iterations, strlen($digest));

            return hash_equals(strtolower($digest), strtolower($actual));
        }

        if (preg_match('/^scrypt:(\d+):(\d+):(\d+)$/', $method, $parameters) === 1 && function_exists('scrypt')) {
            $n = (int) $parameters[1];
            $r = (int) $parameters[2];
            $p = (int) $parameters[3];
            if (! ctype_xdigit($digest) || strlen($digest) < 2 || strlen($digest) > 256
                || $n < 2 || $n > 1_048_576 || ($n & ($n - 1)) !== 0 || $r < 1 || $r > 32 || $p < 1 || $p > 16) {
                return false;
            }
            $actual = scrypt($password, $salt, $n, $r, $p, intdiv(strlen($digest), 2), true);

            return is_string($actual) && hash_equals(strtolower($digest), bin2hex($actual));
        }

        return false;
    }
}
