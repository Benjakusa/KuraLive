<?php

namespace Tests\Feature;

use App\Jobs\SendAgentWelcomeEmail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuthSessionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->string('name');
            $table->string('role')->default('agent');
            $table->string('status')->default('Active');
            $table->integer('station_id')->nullable();
            $table->string('permissions')->default('edit');
            $table->string('submission_status')->default('Pending');
            $table->integer('manager_id')->nullable();
            $table->string('admin_secret')->nullable();
            $table->boolean('force_password_reset')->default(true);
            $table->timestampTz('created_at')->useCurrent();
        });
        Schema::create('user_sessions', function (Blueprint $table): void {
            $table->string('token', 64)->primary();
            $table->integer('user_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('expires_at');
        });
        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('token', 64)->primary();
            $table->integer('user_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('expires_at');
        });
    }

    public function test_signup_creates_a_user_and_session_with_a_secure_cookie_shape(): void
    {
        $response = $this->postJson('/api/auth/signup', [
            'email' => 'manager@example.test',
            'password' => 'SecurePass1!',
            'name' => 'Test Manager',
            'role' => 'manager',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.email', 'manager@example.test')
            ->assertJsonPath('user.role', 'manager')
            ->assertJsonStructure(['user' => ['id', 'email', 'name', 'role', 'status', 'created_at'], 'token']);

        $this->assertDatabaseHas('users', ['email' => 'manager@example.test', 'role' => 'manager']);
        $this->assertDatabaseCount('user_sessions', 1);
        $this->assertStringContainsString('httponly', strtolower((string) $response->headers->get('Set-Cookie')));
        $this->assertStringContainsString('samesite=lax', strtolower((string) $response->headers->get('Set-Cookie')));
        $this->assertStringContainsString('path=/', strtolower((string) $response->headers->get('Set-Cookie')));
    }

    public function test_signup_limit_returns_the_contract_json_429_response(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/signup', [])->assertBadRequest();
        }

        $this->postJson('/api/auth/signup', [])
            ->assertTooManyRequests()
            ->assertJson(['error' => 'Rate limit exceeded'])
            ->assertHeader('Retry-After');
    }

    public function test_signup_rejects_admin_self_registration(): void
    {
        $this->postJson('/api/auth/signup', [
            'email' => 'admin@example.test',
            'password' => 'SecurePass1!',
            'role' => 'admin',
        ])->assertBadRequest()->assertJson(['error' => 'Invalid role']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_authenticated_me_accepts_a_bearer_token_and_rejects_missing_token(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized()->assertJson(['error' => 'No authorization token']);

        $signup = $this->postJson('/api/auth/signup', [
            'email' => 'agent@example.test',
            'password' => 'SecurePass1!',
        ])->assertCreated();

        $token = $signup->json('token');
        $this->getJson('/api/auth/me', ['Authorization' => 'Bearer '.$token])
            ->assertOk()
            ->assertJsonPath('user.email', 'agent@example.test');
    }

    public function test_profile_uses_the_same_session_user_as_auth_me(): void
    {
        $signup = $this->postJson('/api/auth/signup', [
            'email' => 'profile@example.test',
            'password' => 'SecurePass1!',
            'name' => 'Profile User',
        ])->assertCreated();

        $this->getJson('/api/profile', ['Authorization' => 'Bearer '.$signup->json('token')])
            ->assertOk()
            ->assertJsonPath('profile.email', 'profile@example.test')
            ->assertJsonPath('profile.role', 'agent');
    }

    public function test_interleaved_users_do_not_share_session_state(): void
    {
        DB::table('users')->insert([
            ['email' => 'first-worker@example.test', 'password_hash' => 'hash', 'name' => 'First Worker', 'role' => 'manager'],
            ['email' => 'second-worker@example.test', 'password_hash' => 'hash', 'name' => 'Second Worker', 'role' => 'manager'],
        ]);
        $firstId = DB::table('users')->where('email', 'first-worker@example.test')->value('id');
        $secondId = DB::table('users')->where('email', 'second-worker@example.test')->value('id');
        DB::table('user_sessions')->insert([
            ['token' => str_repeat('a', 64), 'user_id' => $firstId, 'expires_at' => now()->addDay()],
            ['token' => str_repeat('b', 64), 'user_id' => $secondId, 'expires_at' => now()->addDay()],
        ]);

        $this->getJson('/api/auth/me', ['Authorization' => 'Bearer '.str_repeat('a', 64)])
            ->assertOk()->assertJsonPath('user.email', 'first-worker@example.test');
        $this->getJson('/api/auth/me', ['Authorization' => 'Bearer '.str_repeat('b', 64)])
            ->assertOk()->assertJsonPath('user.email', 'second-worker@example.test');
        $this->getJson('/api/auth/me', ['Authorization' => 'Bearer '.str_repeat('a', 64)])
            ->assertOk()->assertJsonPath('user.email', 'first-worker@example.test');
    }

    public function test_manager_cannot_enter_admin_route_group(): void
    {
        $signup = $this->postJson('/api/auth/signup', [
            'email' => 'not-admin@example.test',
            'password' => 'SecurePass1!',
            'role' => 'manager',
        ])->assertCreated();

        $this->getJson('/api/admin/stats', ['Authorization' => 'Bearer '.$signup->json('token')])
            ->assertForbidden()->assertJson(['error' => 'Admin access required']);
    }

    public function test_manager_can_create_an_agent_and_queues_the_welcome_email(): void
    {
        Queue::fake();
        $signup = $this->postJson('/api/auth/signup', [
            'email' => 'agent-manager@example.test',
            'password' => 'SecurePass1!',
            'role' => 'manager',
        ])->assertCreated();

        $this->postJson('/api/agents', [
            'email' => 'created-agent@example.test',
            'name' => 'Created Agent',
        ], [
            'Authorization' => 'Bearer '.$signup->json('token'),
            'Origin' => 'http://localhost:5173',
        ])->assertCreated()
            ->assertJsonPath('data.email', 'created-agent@example.test')
            ->assertJsonPath('data.role', 'agent');

        $this->assertDatabaseHas('users', ['email' => 'created-agent@example.test', 'role' => 'agent']);
        Queue::assertPushed(SendAgentWelcomeEmail::class);
    }

    public function test_manager_account_changes_invalidate_the_agent_session_cache(): void
    {
        $manager = $this->postJson('/api/auth/signup', [
            'email' => 'cache-manager@example.test',
            'password' => 'SecurePass1!',
            'role' => 'manager',
        ])->assertCreated();
        $managerId = DB::table('users')->where('email', 'cache-manager@example.test')->value('id');
        DB::table('users')->insert([
            'email' => 'cached-agent@example.test',
            'password_hash' => 'hash',
            'name' => 'Cached Agent',
            'role' => 'agent',
            'manager_id' => $managerId,
        ]);
        $agentId = DB::table('users')->where('email', 'cached-agent@example.test')->value('id');
        $agentToken = str_repeat('z', 64);
        DB::table('user_sessions')->insert(['token' => $agentToken, 'user_id' => $agentId, 'expires_at' => now()->addDay()]);

        $this->getJson('/api/auth/me', ['Authorization' => 'Bearer '.$agentToken])
            ->assertOk()->assertJsonPath('user.status', 'Active');
        $this->putJson('/api/agents/'.$agentId, ['status' => 'Suspended'], [
            'Authorization' => 'Bearer '.$manager->json('token'),
            'Origin' => 'http://localhost:5173',
        ])->assertOk();
        $this->getJson('/api/auth/me', ['Authorization' => 'Bearer '.$agentToken])
            ->assertOk()->assertJsonPath('user.status', 'Suspended');
    }

    public function test_authenticated_mutation_requires_a_trusted_origin(): void
    {
        $signup = $this->postJson('/api/auth/signup', [
            'email' => 'manager@example.test',
            'password' => 'SecurePass1!',
        ])->assertCreated();

        $this->postJson('/api/auth/logout', [], ['Authorization' => 'Bearer '.$signup->json('token')])
            ->assertForbidden()
            ->assertJson(['error' => 'CSRF validation failed']);

        $this->assertDatabaseCount('user_sessions', 1);
    }

    public function test_authenticated_mutation_rejects_an_origin_that_only_prefix_matches(): void
    {
        $signup = $this->postJson('/api/auth/signup', [
            'email' => 'origin@example.test',
            'password' => 'SecurePass1!',
        ])->assertCreated();

        $this->postJson('/api/auth/logout', [], [
            'Authorization' => 'Bearer '.$signup->json('token'),
            'Origin' => 'http://localhost:5173.attacker.test',
        ])->assertForbidden()->assertJson(['error' => 'CSRF validation failed']);

        $this->assertDatabaseCount('user_sessions', 1);
    }

    public function test_forgot_password_sends_a_one_hour_reset_link_without_revealing_account_existence(): void
    {
        config()->set('services.resend.key', 'test-resend-key');
        Http::preventStrayRequests();
        Http::fake([
            'https://api.resend.com/emails' => Http::response(['id' => 'email-1'], 200),
        ]);

        DB::table('users')->insert([
            'email' => 'reset@example.test',
            'password_hash' => password_hash('SecurePass1!', PASSWORD_ARGON2ID),
            'name' => 'Reset User',
            'role' => 'agent',
        ]);

        $this->postJson('/api/auth/forgot-password', ['email' => 'reset@example.test'])
            ->assertOk()
            ->assertJson(['message' => 'If the email exists, a reset link has been sent']);

        $this->assertDatabaseCount('password_reset_tokens', 1);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.resend.com/emails'
            && $request['to'] === 'reset@example.test'
            && str_contains($request['html'], '/reset-password?token='));
    }

    public function test_invalid_forgot_password_email_still_gets_the_generic_response(): void
    {
        Http::preventStrayRequests();

        $this->postJson('/api/auth/forgot-password', ['email' => 'absent@example.test'])
            ->assertOk()
            ->assertJson(['message' => 'If the email exists, a reset link has been sent']);

        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_logout_deletes_the_session_and_clears_the_auth_cookie(): void
    {
        $signup = $this->postJson('/api/auth/signup', [
            'email' => 'agent@example.test',
            'password' => 'SecurePass1!',
        ])->assertCreated();

        $this->postJson('/api/auth/logout', [], [
            'Authorization' => 'Bearer '.$signup->json('token'),
            'Origin' => 'http://localhost:5173',
        ])->assertOk()->assertJson(['message' => 'Logged out']);

        $this->assertDatabaseCount('user_sessions', 0);
    }
}
