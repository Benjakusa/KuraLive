<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ResendMailer
{
    public function sendAgentWelcome(string $email, string $name, string $loginUrl): bool
    {
        $apiKey = (string) config('services.resend.key', '');
        if ($apiKey === '') {
            Log::warning('RESEND_API_KEY is not configured; agent welcome email was not sent');

            return false;
        }

        try {
            $response = Http::withToken($apiKey)->acceptJson()->timeout(10)->post('https://api.resend.com/emails', [
                'from' => 'Uchaguzi360 Support <onboarding@resend.dev>',
                'to' => $email,
                'subject' => 'Your Uchaguzi360 Agent Account Has Been Created',
                'html' => '<div style="font-family:sans-serif;max-width:600px;margin:0 auto;color:#1a202c">'
                    .'<h2 style="color:#008080">Welcome to Uchaguzi360, '.e($name).'!</h2>'
                    .'<p>An administrator has created an agent account for you.</p>'
                    .'<p>Please use the Forgot Password flow to set your password before signing in.</p>'
                    .'<a href="'.e($loginUrl).'">Go to Login</a></div>',
            ]);

            if (! $response->successful()) {
                Log::error('Resend rejected agent welcome email', ['status' => $response->status()]);

                return false;
            }

            return true;
        } catch (Throwable $exception) {
            Log::error('Resend agent welcome email failed', ['error' => $exception::class]);

            return false;
        }
    }

    public function sendPasswordReset(string $email, string $name, string $resetLink): bool
    {
        $apiKey = (string) config('services.resend.key', '');
        if ($apiKey === '') {
            Log::warning('RESEND_API_KEY is not configured; password reset email was not sent');

            return false;
        }

        $safeName = e($name);
        $safeLink = e($resetLink);
        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout(10)
                ->post('https://api.resend.com/emails', [
                    'from' => 'Uchaguzi360 Support <onboarding@resend.dev>',
                    'to' => $email,
                    'subject' => 'Reset Your Uchaguzi360 Password',
                    'html' => '<div style="font-family:sans-serif;max-width:600px"><h2>Password Reset Request</h2>'
                        .'<p>Hi '.$safeName.',</p><p>Click the link below to reset your password. This link expires in 1 hour.</p>'
                        .'<a href="'.$safeLink.'">Reset Password</a><p>If you did not request this, please ignore this email.</p></div>',
                ]);

            if (! $response->successful()) {
                Log::error('Resend rejected password reset email', ['status' => $response->status()]);

                return false;
            }

            return true;
        } catch (Throwable $exception) {
            Log::error('Resend password reset request failed', ['error' => $exception::class]);

            return false;
        }
    }
}
