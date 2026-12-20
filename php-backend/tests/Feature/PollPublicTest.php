<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PollPublicTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('email');
            $table->string('password_hash');
            $table->string('name');
            $table->string('role');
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
        Schema::create('polls', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('manager_id');
            $table->integer('election_id')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('questions');
            $table->string('status');
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->string('share_token')->unique();
            $table->text('settings');
            $table->timestampTz('created_at')->useCurrent();
        });
        Schema::create('stations', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('manager_id');
            $table->string('name')->nullable();
            $table->string('county')->nullable();
            $table->string('constituency')->nullable();
            $table->string('ward')->nullable();
        });
        Schema::create('poll_votes', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('poll_id');
            $table->string('session_hash', 64);
            $table->text('answers');
            $table->text('location');
            $table->string('voter_status');
            $table->unique(['poll_id', 'session_hash']);
        });
    }

    public function test_public_poll_is_cacheable_and_returns_station_locations(): void
    {
        $this->createPoll('load-poll-0001', 'active');

        $response = $this->getJson('/api/public/poll/load-poll-0001')
            ->assertOk()
            ->assertJsonPath('title', 'Public Poll')
            ->assertJsonPath('questions.0.options.0.id', 'yes')
            ->assertJsonPath('locations.0.polling_station', 'Load Station');

        $this->assertStringContainsString('s-maxage=30', (string) $response->headers->get('Cache-Control'));
        $this->getJson('/api/public/poll/load-poll-0001', ['If-None-Match' => $response->headers->get('ETag')])
            ->assertStatus(304);
    }

    public function test_expired_active_poll_is_closed_on_read_without_writing(): void
    {
        $this->createPoll('expired-poll', 'active', now()->subMinute());

        $this->getJson('/api/public/poll/expired-poll')
            ->assertOk()
            ->assertJsonPath('status', 'closed');

        $this->assertDatabaseHas('polls', ['share_token' => 'expired-poll', 'status' => 'active']);
    }

    public function test_draft_poll_is_not_publicly_available(): void
    {
        $this->createPoll('draft-poll', 'draft');

        $this->getJson('/api/public/poll/draft-poll')
            ->assertForbidden()
            ->assertJson(['error' => 'This poll is not yet available']);
    }

    public function test_vote_is_persisted_and_duplicate_vote_is_rejected(): void
    {
        $pollId = $this->createPoll('vote-poll', 'active');

        $payload = [
            'session_hash' => str_repeat('a', 64),
            'answers' => ['0' => 'yes'],
            'location' => ['county' => 'Nairobi'],
        ];
        $this->postJson('/api/public/poll/vote-poll/vote', $payload)
            ->assertOk()
            ->assertJson(['message' => 'Vote recorded']);

        $this->assertDatabaseHas('poll_votes', [
            'poll_id' => $pollId,
            'session_hash' => str_repeat('a', 64),
            'voter_status' => 'unregistered',
        ]);
        $this->postJson('/api/public/poll/vote-poll/vote', $payload)
            ->assertConflict()
            ->assertJson(['error' => 'duplicate']);
    }

    public function test_manager_can_create_update_list_and_delete_a_poll(): void
    {
        $headers = $this->managerHeaders();
        $create = $this->postJson('/api/polls', [
            'title' => 'Manager Poll',
            'questions' => [],
        ], $headers)->assertCreated()
            ->assertJsonPath('data.title', 'Manager Poll');

        $pollId = $create->json('data.id');
        $this->putJson('/api/polls/'.$pollId, ['title' => 'Updated Poll'], $headers)
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated Poll');
        $this->getJson('/api/polls', $headers)
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.vote_count', 0);
        $this->deleteJson('/api/polls/'.$pollId, [], $headers)
            ->assertOk()
            ->assertJson(['message' => 'Poll deleted']);

        $this->assertDatabaseCount('polls', 0);
    }

    public function test_agent_cannot_manage_polls(): void
    {
        $this->getJson('/api/polls', $this->managerHeaders('agent'))
            ->assertForbidden()
            ->assertJson(['error' => 'Manager access required']);
    }

    private function managerHeaders(string $role = 'manager'): array
    {
        $userId = DB::table('users')->insertGetId([
            'email' => 'manager-'.$role.'@example.test',
            'password_hash' => 'test',
            'name' => 'Manager',
            'role' => $role,
            'status' => 'Active',
        ]);
        $token = str_repeat('b', 43);
        DB::table('user_sessions')->insert([
            'token' => $token,
            'user_id' => $userId,
            'expires_at' => now()->addDay(),
        ]);

        return ['Authorization' => 'Bearer '.$token, 'Origin' => 'http://localhost:5173'];
    }

    private function createPoll(string $token, string $status, mixed $endsAt = null): int
    {
        $id = DB::table('polls')->insertGetId([
            'manager_id' => 1,
            'title' => 'Public Poll',
            'description' => 'Poll description',
            'questions' => json_encode([[
                'id' => 'q1',
                'text' => 'Choose',
                'options' => [['id' => 'yes', 'text' => 'Yes']],
            ]], JSON_THROW_ON_ERROR),
            'status' => $status,
            'starts_at' => now()->subMinute(),
            'ends_at' => $endsAt ?? now()->addDay(),
            'share_token' => $token,
            'settings' => json_encode(['allow_unregistered' => true], JSON_THROW_ON_ERROR),
        ]);

        DB::table('stations')->insert([
            'manager_id' => 1,
            'name' => 'Load Station',
            'county' => 'Nairobi',
            'constituency' => 'Westlands',
            'ward' => 'Parklands',
        ]);

        return (int) $id;
    }
}
