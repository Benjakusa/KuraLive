<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = (array) $request->attributes->get('current_user', []);
        if ($role === 'admin' && ! in_array($user['role'] ?? null, ['admin', 'superadmin'], true)) {
            return response()->json(['error' => 'Admin access required'], 403);
        }
        if ($role === 'manager' && ! in_array($user['role'] ?? null, ['manager', 'admin', 'superadmin'], true)) {
            return response()->json(['error' => 'Manager access required'], 403);
        }

        return $next($request);
    }
}
