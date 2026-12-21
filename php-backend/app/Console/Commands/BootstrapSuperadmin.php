<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BootstrapSuperadmin extends Command
{
    protected $signature = 'app:bootstrap-superadmin';

    protected $description = 'Create the initial superadmin from SUPERADMIN_EMAIL and SUPERADMIN_PASSWORD';

    public function handle(): int
    {
        $email = strtolower(trim((string) env('SUPERADMIN_EMAIL', '')));
        $password = (string) env('SUPERADMIN_PASSWORD', '');
        if ($email === '' || $password === '') {
            $this->error('Set SUPERADMIN_EMAIL and SUPERADMIN_PASSWORD for this command.');

            return self::FAILURE;
        }
        if (strlen($password) < 12 || preg_match('/[A-Z]/', $password) !== 1 || preg_match('/[a-z]/', $password) !== 1 || preg_match('/[0-9]/', $password) !== 1 || preg_match('/[^a-zA-Z0-9]/', $password) !== 1) {
            $this->error('The superadmin password must be at least 12 characters and include upper, lower, number, and symbol characters.');

            return self::FAILURE;
        }

        $existing = DB::table('users')->where('email', $email)->first(['id', 'role']);
        if ($existing !== null) {
            if ($existing->role !== 'superadmin') {
                $this->error('That email already belongs to a non-superadmin account.');

                return self::FAILURE;
            }
            $this->info('Superadmin account already exists; no credentials were changed.');

            return self::SUCCESS;
        }

        DB::table('users')->insert([
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_ARGON2ID, ['memory_cost' => 65_536, 'time_cost' => 3, 'threads' => 1]),
            'name' => 'Benja Klusa',
            'role' => 'superadmin',
            'status' => 'Active',
        ]);

        $this->info('Superadmin account created. The first admin login will require authenticator app enrollment.');

        return self::SUCCESS;
    }
}
