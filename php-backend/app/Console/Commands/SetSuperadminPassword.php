<?php

namespace App\Console\Commands;

use App\Services\SessionCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class SetSuperadminPassword extends Command
{
    protected $signature = 'app:set-superadmin-password';

    protected $description = 'Create or update the specified superadmin password from environment variables';

    public function handle(): int
    {
        $email = strtolower(trim((string) env('SUPERADMIN_EMAIL', '')));
        $password = (string) env('SUPERADMIN_PASSWORD', '');
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || $password === '') {
            $this->error('Set a valid SUPERADMIN_EMAIL and SUPERADMIN_PASSWORD for this command.');

            return self::FAILURE;
        }
        if (strlen($password) < 8 || preg_match('/[A-Z]/', $password) !== 1 || preg_match('/[a-z]/', $password) !== 1 || preg_match('/[0-9]/', $password) !== 1 || preg_match('/[!@#$%^&*(),.?":{}|<>_\-]/', $password) !== 1) {
            $this->error('The password must have at least 8 characters, upper and lower case letters, a number, and a symbol.');

            return self::FAILURE;
        }

        $user = DB::table('users')->where('email', $email)->first(['id', 'role']);
        if ($user !== null && $user->role !== 'superadmin') {
            $this->error('That email belongs to a non-superadmin account. No changes were made.');

            return self::FAILURE;
        }

        $passwordHash = password_hash($password, PASSWORD_ARGON2ID, [
            'memory_cost' => 65_536,
            'time_cost' => 3,
            'threads' => 1,
        ]);

        if ($user === null) {
            DB::table('users')->insert([
                'email' => $email,
                'password_hash' => $passwordHash,
                'name' => 'Benja Kusa',
                'role' => 'superadmin',
                'status' => 'Active',
                'force_password_reset' => false,
            ]);
            $this->info('Superadmin account created. Admin MFA enrollment is required at first login.');

            return self::SUCCESS;
        }

        $sessionTokens = DB::table('user_sessions')->where('user_id', $user->id)->pluck('token');
        DB::transaction(function () use ($user, $passwordHash): void {
            DB::table('users')->where('id', $user->id)->update([
                'password_hash' => $passwordHash,
                'force_password_reset' => false,
            ]);
            DB::table('user_sessions')->where('user_id', $user->id)->delete();
        });

        foreach ($sessionTokens as $token) {
            SessionCache::forgetToken((string) $token);
            try {
                Redis::connection()->del('sess:'.hash('sha256', (string) $token));
            } catch (Throwable) {
                // Deleted database sessions will expire from the cache after its short TTL.
            }
        }

        $this->info('Superadmin password updated and existing sessions revoked.');

        return self::SUCCESS;
    }
}
