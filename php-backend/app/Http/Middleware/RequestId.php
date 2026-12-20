<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->header('X-Request-Id');
        $id = is_string($id) && preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $id) ? $id : (string) Str::uuid();
        $request->attributes->set('request_id', $id);

        return $next($request)->header('X-Request-Id', $id);
    }
}
