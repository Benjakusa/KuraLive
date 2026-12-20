<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SocialControllerTest extends TestCase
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
        Schema::create('social_accounts', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->integer('manager_id');
            $table->string('platform');
            $table->string('handle')->nullable();
            $table->string('page_id')->nullable();
            $table->integer('follower_count')->default(0);
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestampTz('token_expires_at')->nullable();
            $table->timestampTz('last_sync')->nullable();
            $table->boolean('connected')->default(false);
            $table->unique(['manager_id', 'platform']);
        });
        Schema::create('scheduled_posts', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->integer('manager_id');
            $table->text('platforms');
            $table->text('content_text');
            $table->text('media_urls');
            $table->timestampTz('scheduled_at')->nullable();
            $table->string('status')->default('draft');
            $table->text('post_ids')->default('{}');
            $table->timestampTz('created_at')->useCurrent();
        });
        Schema::create('social_keywords', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->integer('manager_id');
            $table->string('keyword');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['manager_id', 'keyword']);
        });
    }

    public function test_social_posts_decode_json_fields_and_keywords_are_manager_scoped(): void
    {
        DB::table('users')->insert(['email' => 'social-manager@example.test', 'password_hash' => 'hash', 'name' => 'Social Manager']);
        $managerId = DB::table('users')->where('email', 'social-manager@example.test')->value('id');
        $token = str_repeat('s', 64);
        DB::table('user_sessions')->insert(['token' => $token, 'user_id' => $managerId, 'expires_at' => now()->addDay()]);
        $headers = ['Authorization' => 'Bearer '.$token, 'Origin' => 'http://localhost:5173'];

        $this->postJson('/api/social/keywords', ['keyword' => ' Nairobi '], $headers)
            ->assertCreated()->assertJsonPath('data.keyword', 'nairobi');
        $this->postJson('/api/social/keywords', ['keyword' => 'nairobi'], $headers)
            ->assertStatus(409)->assertJson(['error' => 'Keyword already exists']);

        $this->postJson('/api/social/posts', [
            'content_text' => 'Campaign update',
            'platforms' => ['facebook', 'twitter'],
            'media_urls' => ['https://example.test/poster.png'],
        ], $headers)->assertCreated()
            ->assertJsonPath('data.platforms.0', 'facebook')
            ->assertJsonPath('data.media_urls.0', 'https://example.test/poster.png');

        $this->getJson('/api/social/posts', $headers)->assertOk()
            ->assertJsonPath('data.0.platforms.1', 'twitter');
    }
}
