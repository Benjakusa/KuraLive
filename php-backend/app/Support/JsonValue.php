<?php

namespace App\Support;

class JsonValue
{
    public static function decode(mixed $value, mixed $fallback = null): mixed
    {
        if (is_array($value) || is_object($value)) {
            return $value;
        }
        if (! is_string($value) || $value === '') {
            return $fallback;
        }

        try {
            return json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $fallback;
        }
    }

    public static function encode(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
