<?php

namespace App\Http\Controllers\Api;

use App\Services\ResendMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

class DarajaController
{
    private const SAFARICOM_CIDRS = [
        '196.201.214.0/24', '196.201.214.128/26', '196.201.213.0/24',
        '196.201.213.44/28', '196.201.213.60/28', '196.201.213.32/28',
        '196.201.212.0/24', '10.0.0.0/8',
    ];

    public function stkPush(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $rawPhone = trim((string) ($data['phoneNumber'] ?? ''));
        $amount = filter_var($data['amount'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($rawPhone === '' || $amount === false) {
            return response()->json(['error' => 'Phone number and amount required'], 400);
        }
        $phone = $this->normalizePhone($rawPhone);
        if ($phone === null) {
            return response()->json(['error' => 'Phone number and amount required'], 400);
        }
        $credentials = $this->credentials();
        if ($credentials === null) {
            return response()->json(['error' => 'Failed to get Daraja token'], 500);
        }
        $user = $request->attributes->get('current_user');
        $managerId = $user['role'] === 'manager' ? $user['id'] : ($user['manager_id'] ?? null);
        if ($managerId === null) {
            return response()->json(['error' => 'Payment initiation failed'], 500);
        }
        $timestamp = now()->format('YmdHis');
        $shortCode = (string) config('services.daraja.short_code');
        $password = base64_encode($shortCode.(string) config('services.daraja.passkey').$timestamp);
        $baseUrl = $this->baseUrl();
        $callbackUrl = (string) (config('services.daraja.callback_url') ?: $request->getSchemeAndHttpHost().'/api/daraja/callback');
        try {
            $response = Http::withToken($credentials)->acceptJson()->connectTimeout(3)->timeout(15)->post($baseUrl.'/mpesa/stkpush/v1/processrequest', [
                'BusinessShortCode' => $shortCode,
                'Password' => $password,
                'Timestamp' => $timestamp,
                'TransactionType' => 'CustomerPayBillOnline',
                'Amount' => $amount,
                'PartyA' => $phone,
                'PartyB' => $shortCode,
                'PhoneNumber' => $phone,
                'CallBackURL' => $callbackUrl,
                'AccountReference' => $data['accountReference'] ?? 'Uchaguzi360',
                'TransactionDesc' => $data['transactionDesc'] ?? 'Subscription Payment',
            ]);
        } catch (\Throwable) {
            return response()->json(['error' => 'Payment service temporarily unavailable'], 502);
        }
        if (! $response->successful()) {
            return response()->json(['error' => 'Payment initiation failed'], 500);
        }
        $result = $response->json();
        if (! is_array($result)) {
            return response()->json(['error' => 'Payment initiation failed'], 500);
        }
        DB::table('subscriptions')->where('manager_id', $managerId)->update([
            'pending_payment' => true,
            'pending_plan' => $data['planId'] ?? null,
            'checkout_request_id' => $result['CheckoutRequestID'] ?? null,
            'payment_phone' => $phone,
            'payment_confirmed' => false,
        ]);

        return response()->json($result);
    }

    public function callback(Request $request): JsonResponse
    {
        if (! $this->isSafaricomRequest($request)) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Forbidden'], 403);
        }
        $callback = $request->json()->all();
        if ($callback === []) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Invalid callback data'], 400);
        }
        $stk = $callback['Body']['stkCallback'] ?? [];
        $checkoutId = (string) ($stk['CheckoutRequestID'] ?? '');
        if ($checkoutId === '') {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Missing CheckoutRequestID'], 400);
        }
        $subscription = DB::table('subscriptions')->where('checkout_request_id', $checkoutId)->first();
        if ($subscription === null) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Subscription not found'], 404);
        }
        try {
            DB::transaction(function () use ($stk, $subscription): void {
                if ((int) ($stk['ResultCode'] ?? -1) === 0) {
                    $metadata = [];
                    foreach (($stk['CallbackMetadata']['Item'] ?? []) as $item) {
                        if (isset($item['Name'])) {
                            $metadata[(string) $item['Name']] = $item['Value'] ?? null;
                        }
                    }
                    DB::table('subscriptions')->where('id', $subscription->id)->update([
                        'payment_confirmed' => true,
                        'mpesa_receipt' => $metadata['MpesaReceiptNumber'] ?? null,
                        'updated_at' => now(),
                    ]);
                    $receipt = $metadata['MpesaReceiptNumber'] ?? null;
                    if (is_string($receipt) && $receipt !== '') {
                        DB::table('payment_history')->insertOrIgnore([
                            'id' => (string) Str::uuid(),
                            'manager_id' => $subscription->manager_id,
                            'amount' => $metadata['Amount'] ?? 0,
                            'plan' => $subscription->pending_plan,
                            'payment_method' => 'M-Pesa',
                            'mpesa_receipt' => $receipt,
                            'phone' => $metadata['PhoneNumber'] ?? $subscription->payment_phone,
                            'status' => 'Paid',
                            'created_at' => now(),
                        ]);
                    }
                } else {
                    DB::table('subscriptions')->where('id', $subscription->id)->update([
                        'pending_payment' => false,
                        'pending_plan' => null,
                        'checkout_request_id' => null,
                        'payment_phone' => null,
                        'updated_at' => now(),
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Processing error'], 500);
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Success']);
    }

    public function stkStatus(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $checkoutId = trim((string) ($data['checkoutRequestID'] ?? ''));
        if ($checkoutId === '') {
            return response()->json(['error' => 'CheckoutRequestID required'], 400);
        }
        $user = $request->attributes->get('current_user');
        $managerId = $user['role'] === 'manager' ? $user['id'] : ($user['manager_id'] ?? null);
        if (! DB::table('subscriptions')->where('manager_id', $managerId)->where('checkout_request_id', $checkoutId)->exists()) {
            return response()->json(['error' => 'Status query failed'], 500);
        }
        $credentials = $this->credentials();
        if ($credentials === null) {
            return response()->json(['error' => 'Failed to get Daraja token'], 500);
        }
        $timestamp = now()->format('YmdHis');
        $shortCode = (string) config('services.daraja.short_code');
        $password = base64_encode($shortCode.(string) config('services.daraja.passkey').$timestamp);
        try {
            $response = Http::withToken($credentials)->acceptJson()->connectTimeout(3)->timeout(10)->post($this->baseUrl().'/mpesa/stkpushquery/v1/query', [
                'BusinessShortCode' => $shortCode,
                'Password' => $password,
                'Timestamp' => $timestamp,
                'CheckoutRequestID' => $checkoutId,
            ]);

            return $response->successful() && is_array($response->json())
                ? response()->json($response->json())
                : response()->json(['error' => 'Status query failed'], 500);
        } catch (\Throwable) {
            return response()->json(['error' => 'Payment service unavailable'], 502);
        }
    }

    public function sendAgentEmail(Request $request, ResendMailer $mailer): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $email = trim((string) ($data['email'] ?? ''));
        if ($email === '') {
            return response()->json(['error' => 'Missing email'], 400);
        }
        $success = $mailer->sendAgentWelcome($email, (string) ($data['name'] ?? 'Agent'), rtrim((string) config('app.frontend_url'), '/').'/login');

        return $success
            ? response()->json(['message' => 'Agent onboarding email sent successfully'])
            : response()->json(['error' => 'Failed to send email or email not configured'], 500);
    }

    private function credentials(): ?string
    {
        $cached = Cache::store('redis')->get('daraja_oauth_token');
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $key = (string) config('services.daraja.consumer_key');
        $secret = (string) config('services.daraja.consumer_secret');
        if ($key === '' || $secret === '') {
            return null;
        }
        try {
            $response = Http::withBasicAuth($key, $secret)->acceptJson()->connectTimeout(3)->timeout(10)->get($this->baseUrl().'/oauth/v1/generate?grant_type=client_credentials');
            $token = $response->json('access_token');
            if ($response->successful() && is_string($token) && $token !== '') {
                Cache::store('redis')->put('daraja_oauth_token', $token, now()->addMinutes(50));

                return $token;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private function baseUrl(): string
    {
        return config('services.daraja.environment') === 'production'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke';
    }

    private function isSafaricomRequest(Request $request): bool
    {
        if (config('services.daraja.environment') === 'sandbox') {
            return true;
        }
        $ip = $request->ip();

        return is_string($ip) && IpUtils::checkIp($ip, self::SAFARICOM_CIDRS);
    }

    private function normalizePhone(string $phone): ?string
    {
        $phone = preg_replace('/[\s\-().]/', '', trim($phone)) ?? '';
        if (preg_match('/^0[17]\d{8}$/', $phone) === 1) {
            $phone = '+254'.substr($phone, 1);
        } elseif (preg_match('/^254[17]\d{8}$/', $phone) === 1) {
            $phone = '+'.$phone;
        } elseif (preg_match('/^[17]\d{8}$/', $phone) === 1) {
            $phone = '+254'.$phone;
        }

        return preg_match('/^\+[1-9]\d{7,14}$/', $phone) === 1 ? $phone : null;
    }
}
