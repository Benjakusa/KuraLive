<?php

namespace App\Http\Controllers\Api\Auth;

use App\Services\ResendMailer;
use App\Services\SessionCache;
use App\Support\WerkzeugHash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Cookie;

class AuthController
{
    private const SAFE_FIELDS = [
        'id',
        'email',
        'name',
        'role',
        'status',
        'station_id',
        'permissions',
        'submission_status',
        'manager_id',
        'force_password_reset',
        'created_at',
    ];

    public function signup(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }

        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = $data['password'] ?? '';
        $name = mb_substr((string) ($data['name'] ?? explode('@', $email)[0]), 0, 100);
        $role = $data['role'] ?? 'agent';

        if (! in_array($role, ['agent', 'manager'], true)) {
            return response()->json(['error' => 'Invalid role'], 400);
        }
        $emailError = $this->validateEmail($email);
        if ($emailError !== null) {
            return response()->json(['error' => $emailError], 400);
        }
        $passwordError = $this->validatePassword($password);
        if ($passwordError !== null) {
            return response()->json(['error' => $passwordError], 400);
        }
        if (DB::table('users')->where('email', $email)->exists()) {
            return response()->json(['error' => 'Email already registered'], 409);
        }

        $token = $this->token();
        $user = DB::transaction(function () use ($email, $password, $name, $role, $token): array {
            $row = DB::selectOne(
                'INSERT INTO users (email, password_hash, name, role) VALUES (?, ?, ?, ?) RETURNING id, email, name, role, status, created_at',
                [$email, $this->hashPassword($password), $name, $role],
            );
            DB::table('user_sessions')->insert([
                'token' => $token,
                'user_id' => $row->id,
                'expires_at' => now()->addDays(30),
            ]);

            return (array) $row;
        });

        return $this->sessionResponse(['user' => $user, 'token' => $token], $token, 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }

        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        $adminSecret = (string) ($data['admin_secret'] ?? '');
        if ($email === '' || $password === '') {
            return response()->json(['error' => 'Email and password required'], 400);
        }

        $user = (array) (DB::table('users')
            ->where('email', $email)
            ->first([
                ...self::SAFE_FIELDS,
                'password_hash',
                'admin_secret',
            ]) ?? []);
        if ($user === [] || ! $this->verifyPassword($password, (string) $user['password_hash'])) {
            return response()->json(['error' => 'Invalid email or password'], 401);
        }
        if (($user['status'] ?? null) !== 'Active') {
            return response()->json(['error' => 'Account suspended. Contact your administrator.'], 403);
        }
        if (($user['role'] ?? null) === 'admin') {
            $storedSecret = (string) ($user['admin_secret'] ?? '');
            if ($storedSecret === '' || ! hash_equals($storedSecret, $adminSecret)) {
                return response()->json(['error' => 'Invalid admin credentials'], 403);
            }
        }

        $oldTokens = DB::table('user_sessions')->where('user_id', $user['id'])->pluck('token');
        $token = $this->token();
        DB::transaction(function () use ($user, $token, $password): void {
            DB::table('user_sessions')->where('user_id', $user['id'])->delete();
            DB::table('user_sessions')->insert([
                'token' => $token,
                'user_id' => $user['id'],
                'expires_at' => now()->addDays(30),
            ]);
            if (! password_get_info((string) $user['password_hash'])['algo'] && $this->verifyLegacy($password, (string) $user['password_hash'])) {
                DB::table('users')->where('id', $user['id'])->update(['password_hash' => $this->hashPassword($password)]);
            }
        });

        foreach ($oldTokens as $oldToken) {
            $this->forgetSessionCache((string) $oldToken);
        }

        unset($user['password_hash'], $user['admin_secret']);

        return $this->sessionResponse(['user' => $user, 'token' => $token], $token);
    }

    public function me(Request $request): JsonResponse
    {
        $userId = (string) $request->attributes->get('current_user')['id'];
        $user = DB::table('users')->where('id', $userId)->first(self::SAFE_FIELDS);

        return response()->json(['user' => $user]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = (string) $request->attributes->get('auth_token');
        DB::table('user_sessions')->where('token', $token)->delete();
        $this->forgetSessionCache($token);

        return $this->sessionResponse(['message' => 'Logged out'], '', 200, true);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $userId = (string) $request->attributes->get('current_user')['id'];
        $tokens = DB::table('user_sessions')->where('user_id', $userId)->pluck('token');
        DB::table('user_sessions')->where('user_id', $userId)->delete();
        foreach ($tokens as $token) {
            $this->forgetSessionCache((string) $token);
        }

        return $this->sessionResponse(['message' => 'Logged out of all sessions'], '', 200, true);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }

        $userId = (string) $request->attributes->get('current_user')['id'];
        $newPassword = (string) ($data['new_password'] ?? '');
        if ($newPassword === '') {
            return response()->json(['error' => 'New password is required'], 400);
        }

        $user = (array) DB::table('users')->where('id', $userId)->first(['password_hash', 'force_password_reset']);
        if ($user === []) {
            return response()->json(['error' => 'User not found'], 404);
        }
        if (! $user['force_password_reset']) {
            $currentPassword = (string) ($data['current_password'] ?? '');
            if ($currentPassword === '') {
                return response()->json(['error' => 'Current password is required'], 400);
            }
            if (! $this->verifyPassword($currentPassword, (string) $user['password_hash'])) {
                return response()->json(['error' => 'Current password is incorrect'], 403);
            }
        }

        $passwordError = $this->validatePassword($newPassword);
        if ($passwordError !== null) {
            return response()->json(['error' => $passwordError], 400);
        }

        $oldTokens = DB::table('user_sessions')->where('user_id', $userId)->pluck('token');
        DB::table('users')->where('id', $userId)->update([
            'password_hash' => $this->hashPassword($newPassword),
            'force_password_reset' => false,
        ]);
        DB::table('user_sessions')->where('user_id', $userId)
            ->where('token', '!=', (string) $request->attributes->get('auth_token'))
            ->delete();
        foreach ($oldTokens as $oldToken) {
            $this->forgetSessionCache((string) $oldToken);
        }

        return response()->json(['message' => 'Password updated successfully']);
    }

    public function forgotPassword(Request $request, ResendMailer $mailer): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if ($email === '') {
            return response()->json(['error' => 'Email required'], 400);
        }

        // The reset mail is queued through the configured Laravel mail transport.
        $user = DB::table('users')->where('email', $email)->first(['id', 'email', 'name']);
        if ($user !== null) {
            $token = $this->token();
            DB::table('password_reset_tokens')->insert([
                'token' => $token,
                'user_id' => $user->id,
                'expires_at' => now()->addHour(),
            ]);
            $resetLink = rtrim((string) config('app.frontend_url'), '/').'/reset-password?token='.$token;
            $mailer->sendPasswordReset((string) $user->email, (string) ($user->name ?? 'there'), $resetLink);
        }

        return response()->json(['message' => 'If the email exists, a reset link has been sent']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $token = (string) ($data['token'] ?? '');
        $password = (string) ($data['password'] ?? '');
        if ($token === '' || $password === '') {
            return response()->json(['error' => 'Token and password required'], 400);
        }
        $passwordError = $this->validatePassword($password);
        if ($passwordError !== null) {
            return response()->json(['error' => $passwordError], 400);
        }

        $tokenRow = DB::table('password_reset_tokens')
            ->where('token', $token)
            ->where('expires_at', '>', now())
            ->first(['user_id']);
        if ($tokenRow === null) {
            return response()->json(['error' => 'Invalid or expired reset token'], 401);
        }

        $oldTokens = DB::table('user_sessions')->where('user_id', $tokenRow->user_id)->pluck('token');
        DB::transaction(function () use ($token, $password, $tokenRow): void {
            DB::table('users')->where('id', $tokenRow->user_id)->update([
                'password_hash' => $this->hashPassword($password),
                'force_password_reset' => false,
            ]);
            DB::table('password_reset_tokens')->where('token', $token)->delete();
            DB::table('user_sessions')->where('user_id', $tokenRow->user_id)->delete();
        });
        foreach ($oldTokens as $oldToken) {
            $this->forgetSessionCache((string) $oldToken);
        }

        return response()->json(['message' => 'Password reset successfully']);
    }

    private function validateEmail(string $email): ?string
    {
        return preg_match('/^[a-zA-Z0-9_.+-]+@[a-zA-Z0-9-]+\.[a-zA-Z0-9-.]+$/', $email) === 1
            ? null
            : 'Invalid email format';
    }

    private function validatePassword(string $password): ?string
    {
        if (strlen($password) < 8) {
            return 'Password must be at least 8 characters';
        }
        if (preg_match('/[A-Z]/', $password) !== 1) {
            return 'Password must contain an uppercase letter';
        }
        if (preg_match('/[a-z]/', $password) !== 1) {
            return 'Password must contain a lowercase letter';
        }
        if (preg_match('/[0-9]/', $password) !== 1) {
            return 'Password must contain a number';
        }

        return preg_match('/[!@#$%^&*(),.?":{}|<>_\-]/', $password) === 1
            ? null
            : 'Password must contain a special character';
    }

    private function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID, [
            'memory_cost' => 65_536,
            'time_cost' => 3,
            'threads' => 1,
        ]);
    }

    private function verifyPassword(string $password, string $stored): bool
    {
        if (password_get_info($stored)['algo'] !== null) {
            return password_verify($password, $stored);
        }

        return $this->verifyLegacy($password, $stored);
    }

    private function verifyLegacy(string $password, string $stored): bool
    {
        return WerkzeugHash::verify($password, $stored);
    }

    private function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /** @param array<string, mixed> $body */
    private function sessionResponse(array $body, string $token, int $status = 200, bool $clear = false): JsonResponse
    {
        $response = response()->json($body, $status);
        $response->headers->setCookie(new Cookie(
            'auth_token',
            $clear ? '' : $token,
            $clear ? 1 : time() + 2_592_000,
            '/',
            null,
            ! (bool) config('app.debug'),
            true,
            false,
            Cookie::SAMESITE_LAX,
        ));

        return $response;
    }

    private function forgetSessionCache(string $token): void
    {
        SessionCache::forgetToken($token);
    }
}
