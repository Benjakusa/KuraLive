<?php

namespace App\Http\Controllers\Api;

use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SocialController
{
    private const PLATFORMS = ['facebook', 'twitter', 'instagram', 'tiktok'];

    public function accounts(Request $request): JsonResponse
    {
        $managerId = $request->attributes->get('current_user')['id'];
        $rows = DB::table('social_accounts')->where('manager_id', $managerId)
            ->select('id', 'manager_id', 'platform', 'handle', 'page_id', 'follower_count', 'connected', 'last_sync')->get();
        $existing = $rows->pluck('platform')->all();
        $data = $rows->all();
        foreach (self::PLATFORMS as $platform) {
            if (! in_array($platform, $existing, true)) {
                $data[] = (object) ['platform' => $platform, 'connected' => false, 'handle' => null, 'follower_count' => 0];
            }
        }

        return response()->json(['data' => $data]);
    }

    public function connect(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $platform = $data['platform'] ?? null;
        if (! in_array($platform, self::PLATFORMS, true)) {
            return response()->json(['error' => 'Invalid platform'], 400);
        }
        $managerId = $request->attributes->get('current_user')['id'];
        $id = DB::table('social_accounts')->where('manager_id', $managerId)->where('platform', $platform)->value('id') ?? (string) Str::uuid();
        DB::table('social_accounts')->updateOrInsert(['manager_id' => $managerId, 'platform' => $platform], [
            'id' => $id,
            'handle' => $data['handle'] ?? null,
            'page_id' => $data['page_id'] ?? null,
            'follower_count' => $data['follower_count'] ?? 0,
            'access_token' => $data['access_token'] ?? null,
            'refresh_token' => $data['refresh_token'] ?? null,
            'token_expires_at' => $data['expires_at'] ?? null,
            'connected' => true,
            'last_sync' => now(),
        ]);
        $account = DB::table('social_accounts')->where('id', $id)->first();

        return response()->json(['data' => $account]);
    }

    public function disconnect(Request $request, string $accountId): JsonResponse
    {
        DB::table('social_accounts')->where('id', $accountId)->where('manager_id', $request->attributes->get('current_user')['id'])
            ->update(['connected' => false, 'access_token' => null, 'refresh_token' => null]);

        return response()->json(['message' => 'Disconnected']);
    }

    public function posts(Request $request): JsonResponse
    {
        $query = DB::table('scheduled_posts')->where('manager_id', $request->attributes->get('current_user')['id']);
        if ($request->query('status')) {
            $query->where('status', $request->query('status'));
        }
        $rows = $query->orderByRaw('scheduled_at ASC NULLS LAST')->orderByDesc('created_at')->limit(500)->get();

        return response()->json(['data' => $rows->map(fn (object $row): object => $this->decodeJson($row, ['platforms', 'media_urls', 'post_ids']))]);
    }

    public function createPost(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        if (! ($data['content_text'] ?? null)) {
            return response()->json(['error' => 'content_text is required'], 400);
        }
        $id = (string) Str::uuid();
        $row = [
            'id' => $id,
            'manager_id' => $request->attributes->get('current_user')['id'],
            'platforms' => json_encode($data['platforms'] ?? [], JSON_THROW_ON_ERROR),
            'content_text' => $data['content_text'],
            'media_urls' => json_encode($data['media_urls'] ?? [], JSON_THROW_ON_ERROR),
            'scheduled_at' => $data['scheduled_at'] ?? null,
            'status' => $data['status'] ?? 'draft',
            'created_at' => now(),
        ];
        DB::table('scheduled_posts')->insert($row);
        $created = DB::table('scheduled_posts')->where('id', $id)->first();

        return response()->json(['data' => $created === null ? null : $this->decodeJson($created, ['platforms', 'media_urls', 'post_ids'])], 201);
    }

    public function updatePost(Request $request, string $postId): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $values = array_intersect_key($data, array_flip(['content_text', 'scheduled_at', 'status']));
        foreach (['platforms', 'media_urls'] as $jsonField) {
            if (array_key_exists($jsonField, $data)) {
                $values[$jsonField] = json_encode($data[$jsonField], JSON_THROW_ON_ERROR);
            }
        }
        if ($values !== []) {
            DB::table('scheduled_posts')->where('id', $postId)->where('manager_id', $request->attributes->get('current_user')['id'])->update($values);
        }
        $row = DB::table('scheduled_posts')->where('id', $postId)
            ->where('manager_id', $request->attributes->get('current_user')['id'])->first();

        return response()->json(['data' => $row === null ? null : $this->decodeJson($row, ['platforms', 'media_urls', 'post_ids'])]);
    }

    public function deletePost(Request $request, string $postId): JsonResponse
    {
        DB::table('scheduled_posts')->where('id', $postId)->where('manager_id', $request->attributes->get('current_user')['id'])->delete();

        return response()->json(['message' => 'Post deleted']);
    }

    public function metrics(Request $request): JsonResponse
    {
        $days = min(365, max(1, (int) $request->query('days', 30)));
        $query = DB::table('social_metrics')->where('manager_id', $request->attributes->get('current_user')['id'])->where('date', '>=', now()->subDays($days)->toDateString());
        if ($request->query('platform')) {
            $query->where('platform', $request->query('platform'));
        }

        return response()->json(['data' => $query->orderBy('date')->limit(5000)->get()]);
    }

    public function saveMetric(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        foreach (['platform', 'date'] as $field) {
            if (! isset($data[$field]) || $data[$field] === '') {
                return response()->json(['error' => 'Request body required'], 400);
            }
        }
        DB::table('social_metrics')->upsert([[
            'id' => (string) Str::uuid(),
            'manager_id' => $request->attributes->get('current_user')['id'],
            'platform' => $data['platform'],
            'date' => $data['date'],
            'followers' => $data['followers'] ?? 0,
            'reach' => $data['reach'] ?? 0,
            'impressions' => $data['impressions'] ?? 0,
            'engagements' => $data['engagements'] ?? 0,
            'sentiment_score' => $data['sentiment_score'] ?? 0,
        ]], ['manager_id', 'platform', 'date'], ['followers', 'reach', 'impressions', 'engagements', 'sentiment_score']);

        return response()->json(['message' => 'ok']);
    }

    public function mentions(Request $request): JsonResponse
    {
        return response()->json(['data' => DB::table('social_mentions')->where('manager_id', $request->attributes->get('current_user')['id'])->orderByDesc('mention_at')->limit(100)->get()]);
    }

    public function keywords(Request $request): JsonResponse
    {
        return response()->json(['data' => DB::table('social_keywords')->where('manager_id', $request->attributes->get('current_user')['id'])->orderByDesc('created_at')->get()]);
    }

    public function createKeyword(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $keyword = strtolower(trim((string) ($data['keyword'] ?? '')));
        if ($keyword === '') {
            return response()->json(['error' => 'keyword required'], 400);
        }
        $id = (string) Str::uuid();
        try {
            DB::table('social_keywords')->insert(['id' => $id, 'manager_id' => $request->attributes->get('current_user')['id'], 'keyword' => $keyword]);
        } catch (QueryException) {
            return response()->json(['error' => 'Keyword already exists'], 409);
        }

        return response()->json(['data' => DB::table('social_keywords')->where('id', $id)->first()], 201);
    }

    public function deleteKeyword(Request $request, string $keywordId): JsonResponse
    {
        DB::table('social_keywords')->where('id', $keywordId)->where('manager_id', $request->attributes->get('current_user')['id'])->delete();

        return response()->json(['message' => 'Keyword deleted']);
    }

    public function competitors(Request $request): JsonResponse
    {
        return response()->json(['data' => DB::table('social_competitors')->where('manager_id', $request->attributes->get('current_user')['id'])->orderByDesc('created_at')->limit(500)->get()]);
    }

    public function createCompetitor(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $handle = trim((string) ($data['handle'] ?? ''));
        if ($handle === '') {
            return response()->json(['error' => 'Handle required'], 400);
        }
        $id = (string) Str::uuid();
        DB::table('social_competitors')->insert([
            'id' => $id,
            'manager_id' => $request->attributes->get('current_user')['id'],
            'platform' => $data['platform'] ?? 'twitter',
            'handle' => $handle,
            'follower_count' => $data['follower_count'] ?? 0,
            'engagement_rate' => $data['engagement_rate'] ?? 0,
            'posts_last_30d' => $data['posts_last_30d'] ?? 0,
        ]);

        return response()->json(['data' => DB::table('social_competitors')->where('id', $id)->first()], 201);
    }

    public function deleteCompetitor(Request $request, string $competitorId): JsonResponse
    {
        DB::table('social_competitors')->where('id', $competitorId)->where('manager_id', $request->attributes->get('current_user')['id'])->delete();

        return response()->json(['message' => 'Competitor removed']);
    }

    /** @param list<string> $fields */
    private function decodeJson(object $row, array $fields): object
    {
        foreach ($fields as $field) {
            if (isset($row->{$field}) && is_string($row->{$field})) {
                $decoded = json_decode($row->{$field}, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $row->{$field} = $decoded;
                }
            }
        }

        return $row;
    }
}
