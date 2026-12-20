<?php

namespace App\Http\Controllers\Api;

use App\Support\JsonValue;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class PollController
{
    public function index(Request $request): JsonResponse
    {
        $managerId = $request->attributes->get('current_user')['id'];
        $page = max(1, $request->integer('page', 1));
        $perPage = min(100, $request->integer('per_page', 20));
        $search = (string) $request->query('search', '');
        $base = DB::table('polls')->where('manager_id', $managerId);
        if ($search !== '') {
            $base->where('title', 'ILIKE', '%'.$search.'%');
        }
        $total = (clone $base)->count();
        $rows = $base->orderByDesc('created_at')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get(['*'])
            ->map(function (object $poll): array {
                return $this->decodePoll($poll);
            })->all();
        if ($rows !== []) {
            $counts = DB::table('poll_votes')->whereIn('poll_id', array_column($rows, 'id'))
                ->groupBy('poll_id')
                ->selectRaw('poll_id, COUNT(*) AS vote_count')
                ->pluck('vote_count', 'poll_id');
            foreach ($rows as &$row) {
                $row['vote_count'] = (int) ($counts[$row['id']] ?? 0);
            }
            unset($row);
        }

        return response()->json(['data' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        if (empty($data['title'])) {
            return response()->json(['error' => 'title is required'], 400);
        }

        $poll = DB::table('polls')->insertGetId([
            'manager_id' => $request->attributes->get('current_user')['id'],
            'election_id' => $data['election_id'] ?? null,
            'title' => $data['title'],
            'description' => $data['description'] ?? '',
            'questions' => JsonValue::encode($data['questions'] ?? []),
            'status' => $data['status'] ?? 'draft',
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'share_token' => $this->token(),
            'settings' => JsonValue::encode($data['settings'] ?? [
                'allow_unregistered' => true,
                'require_location' => false,
                'max_location_level' => 'national',
            ]),
        ], 'id');

        $row = (array) DB::table('polls')->where('id', $poll)->first();
        $row['questions'] = JsonValue::decode($row['questions'], []);
        $row['settings'] = JsonValue::decode($row['settings'], []);

        return response()->json(['data' => $row], 201);
    }

    public function show(Request $request, string $pollId): JsonResponse
    {
        $poll = $this->managerPoll($request, $pollId);
        if ($poll === null) {
            return response()->json(['error' => 'Poll not found'], 404);
        }

        return response()->json(['data' => $this->decodePoll($poll)]);
    }

    public function update(Request $request, string $pollId): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $poll = $this->managerPoll($request, $pollId);
        if ($poll === null) {
            return response()->json(['error' => 'Poll not found'], 200);
        }

        $values = [];
        foreach (['title', 'description', 'status', 'starts_at', 'ends_at', 'election_id'] as $column) {
            if (array_key_exists($column, $data)) {
                $values[$column] = $data[$column];
            }
        }
        foreach (['questions', 'settings'] as $column) {
            if (array_key_exists($column, $data)) {
                $values[$column] = JsonValue::encode($data[$column]);
            }
        }
        if ($values !== []) {
            DB::table('polls')->where('id', $pollId)
                ->where('manager_id', $request->attributes->get('current_user')['id'])
                ->update($values);
            $this->invalidatePoll((string) ((array) $poll)['share_token']);
        }

        $updated = $this->managerPoll($request, $pollId);

        return response()->json(['data' => $updated === null ? null : $this->decodePoll($updated)]);
    }

    public function destroy(Request $request, string $pollId): JsonResponse
    {
        $poll = $this->managerPoll($request, $pollId);
        if ($poll !== null) {
            DB::table('polls')->where('id', $pollId)
                ->where('manager_id', $request->attributes->get('current_user')['id'])
                ->delete();
            $this->invalidatePoll((string) ((array) $poll)['share_token']);
        }

        return response()->json(['message' => 'Poll deleted']);
    }

    public function results(Request $request, string $pollId): JsonResponse
    {
        $poll = $this->managerPoll($request, $pollId);
        if ($poll === null) {
            return response()->json(['error' => 'Poll not found'], 404);
        }

        $filters = [];
        foreach (['county', 'constituency', 'ward', 'polling_station'] as $key) {
            if ($request->query($key)) {
                $filters[$key] = (string) $request->query($key);
            }
        }
        $votes = DB::table('poll_votes')->where('poll_id', $pollId);
        foreach ($filters as $key => $value) {
            $votes->whereRaw('location ->> ? = ?', [$key, $value]);
        }
        $totalVotes = (clone $votes)->count();
        $registered = (clone $votes)->where('voter_status', 'registered')->count();
        $questions = JsonValue::decode(((array) $poll)['questions'] ?? null, []);
        $resultsByQuestion = [];
        foreach ($questions as $index => $question) {
            $tally = [];
            $registeredTally = [];
            $unregisteredTally = [];
            foreach ($question['options'] ?? [] as $option) {
                $optionId = is_array($option) ? (string) ($option['id'] ?? '') : (string) $option;
                $tally[$optionId] = 0;
                $registeredTally[$optionId] = 0;
                $unregisteredTally[$optionId] = 0;
            }

            $query = 'SELECT answer.value AS answer, v.voter_status, COUNT(*) AS count '
                .'FROM poll_votes v CROSS JOIN LATERAL jsonb_array_elements_text('
                ."CASE WHEN jsonb_typeof(v.answers -> ?) = 'array' THEN v.answers -> ? "
                .'ELSE jsonb_build_array(v.answers -> ?) END) answer(value) '
                .'WHERE v.poll_id = ? AND answer.value IS NOT NULL';
            $bindings = [(string) $index, (string) $index, (string) $index, $pollId];
            foreach ($filters as $key => $value) {
                $query .= ' AND v.location ->> ? = ?';
                $bindings[] = $key;
                $bindings[] = $value;
            }
            $query .= ' GROUP BY answer.value, v.voter_status';
            foreach (DB::select($query, $bindings) as $row) {
                if (! array_key_exists($row->answer, $tally)) {
                    continue;
                }
                $tally[$row->answer] += (int) $row->count;
                if ($row->voter_status === 'registered') {
                    $registeredTally[$row->answer] += (int) $row->count;
                } else {
                    $unregisteredTally[$row->answer] += (int) $row->count;
                }
            }
            $resultsByQuestion[] = [
                'question' => $question,
                'tally' => $tally,
                'registered_tally' => $registeredTally,
                'unregistered_tally' => $unregisteredTally,
            ];
        }

        $geography = [];
        foreach (['county', 'constituency', 'ward', 'polling_station'] as $level) {
            $query = DB::table('poll_votes')->where('poll_id', $pollId)
                ->whereNotNull(DB::raw("location ->> '$level'"));
            foreach ($filters as $key => $value) {
                $query->whereRaw('location ->> ? = ?', [$key, $value]);
            }
            $geography[$level] = $query->selectRaw("location ->> '$level' AS label, COUNT(*) AS count")
                ->groupByRaw("location ->> '$level'")
                ->pluck('count', 'label')
                ->map(static fn ($count): int => (int) $count)
                ->all();
        }

        return response()->json([
            'poll' => $this->decodePoll($poll),
            'total_votes' => $totalVotes,
            'registered' => $registered,
            'unregistered' => $totalVotes - $registered,
            'results_by_question' => $resultsByQuestion,
            'geographic_breakdown' => array_filter($geography),
        ]);
    }

    private function managerPoll(Request $request, string $pollId): ?object
    {
        return DB::table('polls')
            ->where('id', $pollId)
            ->where('manager_id', $request->attributes->get('current_user')['id'])
            ->first();
    }

    /** @return array<string, mixed> */
    private function decodePoll(object $poll): array
    {
        $row = (array) $poll;
        $row['questions'] = JsonValue::decode($row['questions'] ?? null, []);
        $row['settings'] = JsonValue::decode($row['settings'] ?? null, []);

        return $row;
    }

    private function invalidatePoll(string $shareToken): void
    {
        try {
            Cache::store('redis')->forget('poll:public:'.$shareToken);
            Cache::store('redis')->forget('poll:vote:v2:'.$shareToken);
        } catch (Throwable) {
            // The short poll cache TTL bounds staleness while Redis is unavailable.
        }
    }

    private function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public function publicShow(Request $request, string $shareToken): JsonResponse
    {
        try {
            $payload = Cache::store('redis')->remember(
                'poll:public:'.$shareToken,
                (int) config('services.poll.cache_ttl', 20),
                fn (): array => $this->buildPublicPoll($shareToken),
            );
        } catch (Throwable) {
            $payload = $this->buildPublicPoll($shareToken);
        }

        if (isset($payload['error'])) {
            return response()->json(['error' => $payload['error']], $payload['status'])
                ->header('Cache-Control', 'public, max-age=5, s-maxage=5');
        }

        $etag = '"'.hash('sha256', JsonValue::encode($payload)).'"';
        $headers = [
            'Cache-Control' => 'public, max-age=5, s-maxage=30, stale-while-revalidate=60',
            'ETag' => $etag,
        ];
        if (trim((string) $request->header('If-None-Match', '')) === $etag) {
            return response()->json(null, 304, $headers);
        }

        return response()->json($payload)->withHeaders($headers);
    }

    public function publicVote(Request $request, string $shareToken): JsonResponse
    {
        if (strlen((string) $request->getContent()) > 16_384) {
            return response()->json(['error' => 'Request entity too large'], 413);
        }

        try {
            $cachedPoll = Cache::store('redis')->remember(
                'poll:vote:v2:'.$shareToken,
                5,
                fn (): ?array => $this->pollVoteData($shareToken),
            );
            $poll = is_array($cachedPoll) ? (object) $cachedPoll : null;
        } catch (Throwable) {
            $pollData = $this->pollVoteData($shareToken);
            $poll = $pollData === null ? null : (object) $pollData;
        }
        if ($poll === null) {
            return response()->json(['error' => 'Poll not found'], 404);
        }

        $settings = JsonValue::decode($poll->settings, []);
        $effectiveStatus = $this->effectiveStatus((string) $poll->status, $poll->ends_at);
        if ($effectiveStatus !== 'active') {
            return response()->json(['error' => 'This poll is not currently accepting votes'], 403);
        }

        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $voterStatus = (string) ($data['voter_status'] ?? 'unregistered');
        if ($voterStatus === 'unregistered' && ! ($settings['allow_unregistered'] ?? true)) {
            return response()->json(['error' => 'Only registered voters may participate in this poll'], 403);
        }

        $questions = JsonValue::decode($poll->questions, []);
        $answers = $data['answers'] ?? [];
        $answerError = $this->validateAnswers($questions, $answers);
        if ($answerError !== null) {
            return response()->json(['error' => $answerError], 400);
        }

        $sessionHash = (string) ($data['session_hash'] ?? '');
        if ($sessionHash === '') {
            $sessionHash = hash('sha256', $request->ip().'|'.$request->userAgent());
        }
        if (strlen($sessionHash) > 64) {
            return response()->json(['error' => 'Invalid session_hash'], 400);
        }

        $dedupeKey = 'vote:'.$poll->id.':'.$sessionHash;
        $redisReserved = false;
        try {
            $endsAt = $poll->ends_at ? strtotime((string) $poll->ends_at) : time();
            $ttl = max(60, ($endsAt > time() ? $endsAt : time()) - time() + 604_800);
            $redisReserved = (bool) Cache::store('redis')->add($dedupeKey, 1, $ttl);
            if (! $redisReserved) {
                return response()->json(['error' => 'duplicate'], 409);
            }
        } catch (Throwable) {
            // PostgreSQL's unique constraint remains authoritative when Redis is down.
        }

        try {
            DB::table('poll_votes')->insert([
                'poll_id' => $poll->id,
                'session_hash' => $sessionHash,
                'answers' => JsonValue::encode($answers),
                'location' => JsonValue::encode($data['location'] ?? []),
                'voter_status' => $voterStatus,
            ]);
        } catch (QueryException $exception) {
            if ($redisReserved) {
                try {
                    Cache::store('redis')->forget($dedupeKey);
                } catch (Throwable) {
                    // PostgreSQL remains the source of truth for vote deduplication.
                }
            }

            if (str_contains($exception->getMessage(), '23505') || str_contains(strtolower($exception->getMessage()), 'unique')) {
                return response()->json(['error' => 'duplicate'], 409);
            }

            return response()->json(['error' => 'Could not record vote'], 400);
        } catch (Throwable) {
            if ($redisReserved) {
                try {
                    Cache::store('redis')->forget($dedupeKey);
                } catch (Throwable) {
                    // PostgreSQL remains the source of truth for vote deduplication.
                }
            }

            return response()->json(['error' => 'Could not record vote'], 400);
        }

        return response()->json([
            'message' => 'Vote recorded',
            'ends_at' => $poll->ends_at === null ? null : (string) $poll->ends_at,
        ]);
    }

    private function readDatabase(): ConnectionInterface
    {
        return app()->environment('testing') ? DB::connection('sqlite') : DB::connection('pgsql_read');
    }

    /** @return array<string, mixed>|null */
    private function pollVoteData(string $shareToken): ?array
    {
        $poll = $this->readDatabase()->table('polls')
            ->where('share_token', $shareToken)
            ->first(['id', 'manager_id', 'status', 'ends_at', 'questions', 'settings']);

        return $poll === null ? null : (array) $poll;
    }

    /** @return array<string, mixed> */
    private function buildPublicPoll(string $shareToken): array
    {
        $poll = $this->readDatabase()->table('polls')
            ->where('share_token', $shareToken)
            ->first(['id', 'manager_id', 'title', 'description', 'status', 'starts_at', 'ends_at', 'questions', 'settings']);
        if ($poll === null) {
            return ['error' => 'Poll not found', 'status' => 404];
        }
        if ($poll->status === 'draft') {
            return ['error' => 'This poll is not yet available', 'status' => 403];
        }

        try {
            $locations = Cache::store('redis')->remember(
                'poll:locations:'.$poll->manager_id,
                300,
                fn (): array => $this->readDatabase()->table('stations')
                    ->where('manager_id', $poll->manager_id)
                    ->whereNotNull('name')
                    ->get(['county', 'constituency', 'ward', 'name as polling_station'])
                    ->map(static fn (object $row): array => (array) $row)
                    ->all(),
            );
        } catch (Throwable) {
            $locations = $this->readDatabase()->table('stations')
                ->where('manager_id', $poll->manager_id)
                ->whereNotNull('name')
                ->get(['county', 'constituency', 'ward', 'name as polling_station'])
                ->map(static fn (object $row): array => (array) $row)
                ->all();
        }

        return [
            'id' => (string) $poll->id,
            'title' => $poll->title,
            'description' => $poll->description,
            'status' => $this->effectiveStatus((string) $poll->status, $poll->ends_at),
            'starts_at' => $poll->starts_at === null ? null : (string) $poll->starts_at,
            'ends_at' => $poll->ends_at === null ? null : (string) $poll->ends_at,
            'questions' => JsonValue::decode($poll->questions, []),
            'settings' => JsonValue::decode($poll->settings, []),
            'share_token' => $shareToken,
            'locations' => $locations,
        ];
    }

    private function effectiveStatus(string $status, mixed $endsAt): string
    {
        if ($status === 'active' && $endsAt !== null && strtotime((string) $endsAt) < time()) {
            return 'closed';
        }

        return $status;
    }

    /** @param array<int|string, array<string, mixed>> $questions */
    private function validateAnswers(array $questions, mixed $answers): ?string
    {
        if (! is_array($answers)) {
            return 'Invalid answers';
        }

        foreach ($questions as $index => $question) {
            $answer = $answers[(string) $index] ?? null;
            if (($question['required'] ?? false) && ($answer === null || $answer === '' || $answer === [])) {
                return 'Answer required';
            }
            if ($answer === null) {
                continue;
            }

            $options = $question['options'] ?? [];
            $optionIds = array_map(static fn ($option): string => is_array($option) ? (string) ($option['id'] ?? '') : (string) $option, $options);
            $values = is_array($answer) ? $answer : [$answer];
            foreach ($values as $value) {
                if (! is_string($value) || ($optionIds !== [] && ! in_array($value, $optionIds, true))) {
                    return 'Invalid answer';
                }
            }
            if (count($values) > 100 || strlen(JsonValue::encode($answer)) > 2_048) {
                return 'Invalid answer';
            }
        }

        return null;
    }
}
