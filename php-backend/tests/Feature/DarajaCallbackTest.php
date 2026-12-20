<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DarajaCallbackTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->integer('manager_id');
            $table->string('pending_plan')->nullable();
            $table->string('checkout_request_id')->nullable();
            $table->string('payment_phone')->nullable();
            $table->string('mpesa_receipt')->nullable();
            $table->boolean('pending_payment')->default(true);
            $table->boolean('payment_confirmed')->default(false);
            $table->timestampTz('updated_at')->nullable();
        });
        Schema::create('payment_history', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->integer('manager_id');
            $table->decimal('amount', 10, 2);
            $table->string('plan')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('mpesa_receipt')->nullable()->unique();
            $table->string('phone')->nullable();
            $table->string('status')->nullable();
            $table->timestampTz('created_at')->nullable();
        });
    }

    public function test_successful_callback_is_idempotent_for_payment_history(): void
    {
        DB::table('subscriptions')->insert([
            'id' => 'sub-1',
            'manager_id' => 22,
            'pending_plan' => 'pro',
            'checkout_request_id' => 'ws_CO_123',
            'payment_phone' => '+254712345678',
            'pending_payment' => true,
        ]);
        $payload = [
            'Body' => [
                'stkCallback' => [
                    'CheckoutRequestID' => 'ws_CO_123',
                    'ResultCode' => 0,
                    'ResultDesc' => 'The service request is processed successfully.',
                    'CallbackMetadata' => ['Item' => [
                        ['Name' => 'Amount', 'Value' => 1000],
                        ['Name' => 'MpesaReceiptNumber', 'Value' => 'QAB123XYZ'],
                        ['Name' => 'PhoneNumber', 'Value' => 254712345678],
                    ]],
                ],
            ],
        ];

        $this->postJson('/api/daraja/callback', $payload)
            ->assertOk()->assertExactJson(['ResultCode' => 0, 'ResultDesc' => 'Success']);
        $this->postJson('/api/daraja/callback', $payload)
            ->assertOk()->assertExactJson(['ResultCode' => 0, 'ResultDesc' => 'Success']);

        $this->assertDatabaseCount('payment_history', 1);
        $this->assertDatabaseHas('subscriptions', ['id' => 'sub-1', 'payment_confirmed' => true, 'mpesa_receipt' => 'QAB123XYZ']);
    }
}
