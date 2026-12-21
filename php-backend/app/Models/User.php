<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['email', 'password_hash', 'name', 'role', 'status', 'station_id', 'permissions', 'submission_status', 'manager_id', 'force_password_reset'])]
#[Hidden(['password_hash', 'admin_secret', 'totp_secret', 'mfa_last_used_step'])]
class User extends Authenticatable
{
    use Notifiable;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $authPasswordName = 'password_hash';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'force_password_reset' => 'boolean',
            'created_at' => 'datetime',
        ];
    }
}
