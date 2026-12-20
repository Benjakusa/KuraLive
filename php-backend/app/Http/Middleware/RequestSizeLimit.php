<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequestSizeLimit
{
    private const MAX_BYTES = 16 * 1024 * 1024;

    public function handle(Request $request, Closure $next): Response
    {
        $contentLength = $request->server('CONTENT_LENGTH');

        if (is_numeric($contentLength) && (int) $contentLength > self::MAX_BYTES) {
            return response()->json(['error' => 'Request entity too large'], 413);
        }

        return $next($request);
    }
}
