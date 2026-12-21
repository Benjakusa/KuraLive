<?php

namespace App\Http\Controllers\Api\Auth;

use App\Services\ResendMailer;
use App\Services\SessionCache;
use App\Support\WerkzeugHash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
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
        $expectedRole = (string) ($data['expected_role'] ?? '');
        if ($email === '' || $password === '') {
            return response()->json(['error' => 'Email and password required'], 400);
        }

        $user = (array) (DB::table('users')
            ->where('email', $email)
            ->first([
                ...self::SAFE_FIELDS,
                'password_hash',
                'totp_secret',
                'totp_enabled',
            ]) ?? []);
        if ($user === [] || ! $this->verifyPassword($password, (string) $user['password_hash'])) {
            return response()->json(['error' => 'Invalid email or password'], 401);
        }
        if (($user['status'] ?? null) !== 'Active') {
            return response()->json(['error' => 'Account suspended. Contact your administrator.'], 403);
        }
        if (($expectedRole === 'admin' && ! in_array($user['role'] ?? null, ['admin', 'superadmin'], true))
            || (in_array($expectedRole, ['agent', 'manager'], true) && ($user['role'] ?? null) !== $expectedRole)) {
            return response()->json(['error' => 'Invalid email or password'], 401);
        }
        if (in_array($user['role'] ?? null, ['admin', 'superadmin'], true)) {
            $challenge = $this->token();
            $secret = empty($user['totp_secret']) ? $this->base32Encode(random_bytes(20)) : null;
            Cache::put('admin-mfa:'.hash('sha256', $challenge), [
                'user_id' => (string) $user['id'],
                'secret' => $secret,
            ], now()->addMinutes(5));

            return response()->json([
                'mfa_required' => true,
                'challenge' => $challenge,
                'enrollment' => $secret === null ? null : [
                    'secret' => $secret,
                    'otpauth_url' => 'otpauth://totp/'.rawurlencode('KuraLive:'.$email).'?secret='.$secret.'&issuer=KuraLive&algorithm=SHA1&digits=6&period=30',
                ],
            ]);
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

        unset($user['password_hash'], $user['totp_secret'], $user['totp_enabled']);

        return $this->sessionResponse(['user' => $user, 'token' => $token], $token);
    }

    public function verifyAdminMfa(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        $challenge = (string) ($data['challenge'] ?? '');
        $code = (string) ($data['code'] ?? '');
        if ($challenge === '' || preg_match('/^\d{6}$/', $code) !== 1) {
            return response()->json(['error' => 'Enter the 6 digit authenticator code'], 400);
        }

        $cacheKey = 'admin-mfa:'.hash('sha256', $challenge);
        $challengeData = Cache::get($cacheKey);
        if (! is_array($challengeData)) {
            return response()->json(['error' => 'Admin login challenge expired. Sign in again.'], 401);
        }
        $user = (array) DB::table('users')->where('id', $challengeData['user_id'] ?? '')->first([
            ...self::SAFE_FIELDS, 'totp_secret', 'totp_enabled', 'mfa_last_used_step',
        ]);
        if ($user === [] || ($user['status'] ?? null) !== 'Active' || ! in_array($user['role'] ?? null, ['admin', 'superadmin'], true)) {
            return response()->json(['error' => 'Invalid admin login challenge'], 401);
        }

        $enrolling = ! (bool) ($user['totp_enabled'] ?? false);
        $secret = $enrolling ? (string) ($challengeData['secret'] ?? '') : Crypt::decryptString((string) $user['totp_secret']);
        $step = $this->matchingTotpStep($secret, $code);
        if ($step === null || $step <= (int) ($user['mfa_last_used_step'] ?? -1)) {
            return response()->json(['error' => 'Invalid or already used authenticator code'], 403);
        }

        Cache::forget($cacheKey);

        if ($enrolling) {
            $updated = DB::table('users')->where('id', $user['id'])->where('totp_enabled', false)->update([
                'totp_secret' => Crypt::encryptString($secret),
                'totp_enabled' => true,
                'mfa_last_used_step' => $step,
            ]);
            if ($updated !== 1) {
                return response()->json(['error' => 'Admin MFA enrollment changed. Sign in again.'], 403);
            }
        } else {
            $updated = DB::table('users')->where('id', $user['id'])
                ->where('mfa_last_used_step', '<', $step)->update(['mfa_last_used_step' => $step]);
            if ($updated !== 1) {
                return response()->json(['error' => 'Authenticator code has already been used'], 403);
            }
        }

        unset($user['totp_secret'], $user['totp_enabled'], $user['mfa_last_used_step']);
        $token = $this->token();
        DB::transaction(function () use ($user, $token): void {
            DB::table('user_sessions')->where('user_id', $user['id'])->delete();
            DB::table('user_sessions')->insert([
                'token' => $token,
                'user_id' => $user['id'],
                'expires_at' => now()->addHours(12),
            ]);
        });

        return $this->sessionResponse(['user' => $user, 'token' => $token], $token);
    }

    private function matchingTotpStep(string $secret, string $code): ?int
    {
        $key = $this->base32Decode($secret);
        $currentStep = (int) floor(time() / 30);
        for ($step = $currentStep - 1; $step <= $currentStep + 1; $step++) {
            $counter = pack('N2', ($step >> 32) & 0xFFFFFFFF, $step & 0xFFFFFFFF);
            $hash = hash_hmac('sha1', $counter, $key, true);
            $offset = ord($hash[19]) & 0x0F;
            $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;
            if (hash_equals(str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT), $code)) {
                return $step;
            }
        }

        return null;
    }

    private function base32Encode(string $input): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($input) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) === 5) {
                $encoded .= $alphabet[bindec($chunk)];
            }
        }

        return $encoded;
    }

    private function base32Decode(string $input): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split(strtoupper(rtrim($input, '='))) as $character) {
            $position = strpos($alphabet, $character);
            if ($position === false) {
                return '';
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }
        $decoded = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $decoded .= chr(bindec($chunk));
            }
        }

        return $decoded;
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
