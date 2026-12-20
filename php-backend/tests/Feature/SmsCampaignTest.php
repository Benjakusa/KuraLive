<?php

namespace Tests\Feature;

use App\Jobs\SendSmsCampaign;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SmsCampaignTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->string('name');
            $table->string('role')->default('manager');
            $table->string('status')->default('Active');
            $table->integer('station_id')->nullable();
            $table->string('permissions')->default('edit');
            $table->string('submission_status')->default('Pending');
            $table->integer('manager_id')->nullable();
            $table->boolean('force_password_reset')->default(false);
            $table->timestampTz('created_at')->useCurrent();
        });
        Schema::create('user_sessions', function (Blueprint $table): void {
            $table->string('token', 64)->primary();
            $table->integer('user_id');
            $table->timestampTz('expires_at');
        });
        Schema::create('sms_campaigns', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->integer('manager_id');
            $table->text('message');
            $table->integer('recipient_count');
            $table->integer('sent_count')->default(0);
            $table->integer('failed_count')->default(0);
            $table->string('status');
            $table->text('recipient_numbers');
            $table->timestampTz('scheduled_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });
    }

    public function test_broadcast_queues_a_scoped_campaign_with_normalized_unique_recipients(): void
    {
        Queue::fake();
        DB::table('users')->insert(['email' => 'sms-manager@example.test', 'password_hash' => 'hash', 'name' => 'SMS Manager']);
        $managerId = DB::table('users')->where('email', 'sms-manager@example.test')->value('id');
        $token = str_repeat('m', 64);
        DB::table('user_sessions')->insert(['token' => $token, 'user_id' => $managerId, 'expires_at' => now()->addDay()]);

        $response = $this->postJson('/api/sms/broadcast', [
            'message' => 'Meet at {station}',
            'numbers' => ['0712345678', '254712345678', 'bad'],
        ], [
            'Authorization' => 'Bearer '.$token,
            'Origin' => 'http://localhost:5173',
        ])->assertCreated()
            ->assertJsonPath('data.recipient_count', 1)
            ->assertJsonPath('data.recipient_numbers.0', '+254712345678')
            ->assertJsonPath('invalid_numbers', 2);

        $this->assertDatabaseHas('sms_campaigns', [
            'manager_id' => $managerId,
            'recipient_count' => 1,
            'status' => 'sending',
        ]);
        Queue::assertPushed(SendSmsCampaign::class);
    }
}
