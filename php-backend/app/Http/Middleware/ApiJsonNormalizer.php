<?php

namespace App\Http\Middleware;

use Closure;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiJsonNormalizer
{
    private const JSON_FIELDS = [
        'details', 'results_data', 'stats', 'questions', 'settings', 'answers',
        'location', 'recipient_numbers', 'platforms', 'media_urls', 'post_ids',
        'assignees', 'attachments', 'raw', 'permissions',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($response instanceof JsonResponse && $response->getStatusCode() !== 204) {
            $response->setData($this->normalize($response->getData(true)));
        }

        return $response;
    }

    private function normalize(mixed $value, ?string $key = null): mixed
    {
        if (is_array($value)) {
            foreach ($value as $childKey => $child) {
                $value[$childKey] = $this->normalize($child, is_string($childKey) ? $childKey : null);
            }

            return $value;
        }
        if (is_object($value)) {
            foreach (get_object_vars($value) as $childKey => $child) {
                $value->{$childKey} = $this->normalize($child, $childKey);
            }

            return $value;
        }
        if (! is_string($value)) {
            return $value;
        }
        if ($key !== null && in_array($key, self::JSON_FIELDS, true)) {
            $decoded = json_decode($value);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $this->normalize($decoded, $key);
            }
        }
        if ($key !== null && (str_ends_with($key, '_at') || in_array($key, ['timestamp', 'last_sync'], true))) {
            try {
                return (new DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'))->format('D, d M Y H:i:s').' GMT';
            } catch (\Throwable) {
                return $value;
            }
        }

        return $value;
    }
}
