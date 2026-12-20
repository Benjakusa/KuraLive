<?php

namespace App\Http\Controllers\Api;

use App\Jobs\SendAgentWelcomeEmail;
use App\Services\SessionCache;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CoreController
{
    private const AGENT_COLUMNS = 'id, email, name, role, station_id, permissions, submission_status, status, manager_id, created_at';

    public function profile(Request $request): JsonResponse
    {
        $profile = DB::table('users')->where('id', $this->currentUser($request)['id'])
            ->select('id', 'email', 'name', 'role', 'status', 'station_id', 'permissions', 'submission_status', 'manager_id', 'force_password_reset', 'created_at')
            ->first();

        return response()->json(['profile' => $profile]);
    }

    public function elections(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request);
        $managerId = $this->managerId($this->currentUser($request));
        $query = DB::table('elections')->where('manager_id', $managerId);
        $total = (clone $query)->count();
        $data = $query->select('id', 'details', 'manager_id', 'created_at')->orderByDesc('created_at')
            ->limit($limit)->offset($offset)->get();

        return response()->json(['data' => $data, 'pagination' => $this->page($total, $limit, $offset)]);
    }

    public function saveElection(Request $request): JsonResponse
    {
        if (! $request->has('details') || ! is_array($request->input('details'))) {
            return response()->json(['error' => 'Request body required'], 400);
        }

        DB::transaction(function () use ($request): void {
            $managerId = $this->managerId($this->currentUser($request));
            $id = DB::table('elections')->where('manager_id', $managerId)->value('id');
            if ($id) {
                DB::table('elections')->where('id', $id)->update(['details' => json_encode($request->input('details'), JSON_THROW_ON_ERROR)]);
            } else {
                DB::table('elections')->insert(['id' => (string) Str::uuid(), 'details' => json_encode($request->input('details'), JSON_THROW_ON_ERROR), 'manager_id' => $managerId]);
            }
        });

        return response()->json(['message' => 'Election saved']);
    }

    public function stations(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request);
        $user = $this->currentUser($request);
        $query = DB::table('stations');
        if ($user['role'] === 'agent') {
            $query->where('id', $user['station_id']);
        } else {
            $managerId = $user['role'] === 'manager' ? $user['id'] : ($request->query('manager_id') ?: $user['manager_id']);
            $query->where('manager_id', $managerId);
        }
        $total = (clone $query)->count();
        $rows = $query->orderBy('name')->limit($limit)->offset($offset)->get();

        return response()->json(['data' => $rows, 'pagination' => $this->page($total, $limit, $offset)]);
    }

    public function createStation(Request $request): JsonResponse
    {
        if (! $request->has('name')) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        if (! $request->input('name')) {
            return response()->json(['error' => 'Station name is required'], 400);
        }

        try {
            $stationId = (string) Str::uuid();
            DB::table('stations')->insert([
                'id' => $stationId,
                'name' => $request->input('name'),
                'county' => $request->input('county'),
                'constituency' => $request->input('constituency'),
                'ward' => $request->input('ward'),
                'registered_voters' => $request->input('registered_voters', 0),
                'code' => $request->input('code'),
                'location' => $request->input('location'),
                'agent_id' => $request->input('agent_id'),
                'manager_id' => $this->managerId($this->currentUser($request)),
            ]);
        } catch (QueryException) {
            return response()->json(['error' => 'Failed to create station'], 400);
        }

        return response()->json(['data' => DB::table('stations')->where('id', $stationId)->first()], 201);
    }

    public function deleteStation(Request $request, string $stationId): JsonResponse
    {
        if (DB::table('stations')->where('id', $stationId)->where('manager_id', $this->currentUser($request)['id'])->delete() === 0) {
            return response()->json(['error' => 'Station not found or unauthorized'], 404);
        }

        return response()->json(['message' => 'Station deleted']);
    }

    public function agents(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request);
        $user = $this->currentUser($request);
        $query = DB::table('users');
        if ($user['role'] === 'manager') {
            $query->where('role', 'agent')->where('manager_id', $user['id']);
        } else {
            $query->where('id', $user['id']);
        }
        $total = (clone $query)->count();
        $rows = $query->selectRaw(self::AGENT_COLUMNS)->orderBy('name')->limit($limit)->offset($offset)->get();

        return response()->json(['data' => $rows, 'pagination' => $this->page($total, $limit, $offset)]);
    }

    public function createAgent(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        if (! ($data['email'] ?? null)) {
            return response()->json(['error' => 'Agent email is required'], 400);
        }
        $email = strtolower(trim((string) $data['email']));
        if ($email === '') {
            return response()->json(['error' => 'Agent email is required'], 400);
        }

        $user = $this->currentUser($request);
        $managerId = $user['role'] === 'manager' ? $user['id'] : ($data['manager_id'] ?? null);
        $password = (string) (($data['password'] ?? '') ?: (bin2hex(random_bytes(6)).'A1!'));
        try {
            $agentId = DB::table('users')->insertGetId([
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_ARGON2ID, ['memory_cost' => 65_536, 'time_cost' => 3, 'threads' => 1]),
                'name' => $data['name'] ?? 'Agent',
                'role' => 'agent',
                'station_id' => $data['stationId'] ?? null,
                'permissions' => $data['permissions'] ?? 'edit',
                'submission_status' => $data['submissionStatus'] ?? 'Pending',
                'status' => $data['status'] ?? 'Active',
                'manager_id' => $managerId,
                'force_password_reset' => true,
            ], 'id');
        } catch (QueryException) {
            return response()->json(['error' => 'Failed to create agent'], 400);
        }

        SendAgentWelcomeEmail::dispatch(
            $email,
            (string) ($data['name'] ?? 'Agent'),
            rtrim((string) config('app.frontend_url'), '/').'/login',
        );

        return response()->json(['data' => DB::table('users')->where('id', $agentId)->selectRaw(self::AGENT_COLUMNS)->first()], 201);
    }

    public function updateAgent(Request $request, string $agentId): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $values = array_intersect_key($data, array_flip(['name', 'email', 'status', 'station_id', 'permissions', 'submission_status']));
        if ($values === []) {
            return response()->json(['error' => 'Agent not found, unauthorized, or no valid fields supplied'], 404);
        }
        $managerId = $this->currentUser($request)['id'];
        $updated = DB::table('users')->where('id', $agentId)->where('manager_id', $managerId)->where('role', 'agent')->update($values);
        if ($updated === 0) {
            return response()->json(['error' => 'Agent not found, unauthorized, or no valid fields supplied'], 404);
        }
        if (array_intersect(['email', 'status', 'station_id', 'permissions', 'submission_status'], array_keys($values)) !== []) {
            SessionCache::forgetUser($agentId);
        }

        return response()->json(['data' => DB::table('users')->where('id', $agentId)->selectRaw(self::AGENT_COLUMNS)->first()]);
    }

    public function deleteAgent(Request $request, string $agentId): JsonResponse
    {
        $deleted = DB::table('users')->where('id', $agentId)->where('manager_id', $this->currentUser($request)['id'])->where('role', 'agent')->delete();
        if ($deleted === 0) {
            return response()->json(['error' => 'Agent not found or unauthorized'], 404);
        }
        SessionCache::forgetUser($agentId);

        return response()->json(['message' => 'Agent deleted']);
    }

    public function results(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request);
        $user = $this->currentUser($request);
        $query = DB::table('results');
        if ($user['role'] === 'manager') {
            $query->where('manager_id', $request->query('manager_id') ?: $user['id']);
        } elseif ($user['role'] === 'agent') {
            $query->where('agent_id', $user['id']);
        } else {
            return response()->json(['data' => [], 'pagination' => $this->page(0, $limit, $offset)]);
        }
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('timestamp')->limit($limit)->offset($offset)->get();

        return response()->json(['data' => $rows, 'pagination' => $this->page($total, $limit, $offset)]);
    }

    public function submitResult(Request $request): JsonResponse
    {
        if (! $request->has('station_id')) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        if (! $request->input('station_id')) {
            return response()->json(['error' => 'Station ID is required'], 400);
        }

        $user = $this->currentUser($request);
        if ($user['role'] !== 'agent') {
            return response()->json(['error' => 'Failed to submit result'], 400);
        }

        try {
            $resultId = DB::transaction(function () use ($request, $user): string {
                $agent = DB::table('users')->where('id', $user['id'])->lockForUpdate()->first(['submission_status']);
                if ($agent && in_array($agent->submission_status, ['Submitted', 'Locked'], true)) {
                    return '';
                }

                $resultId = (string) Str::uuid();
                DB::table('results')->insert([
                    'id' => $resultId,
                    'station_id' => $request->input('station_id'),
                    'agent_id' => $user['id'],
                    'manager_id' => $user['manager_id'],
                    'station_name' => $request->input('station_name'),
                    'agent_name' => $request->input('agent_name'),
                    'results_data' => json_encode($request->input('results_data', []), JSON_THROW_ON_ERROR),
                    'stats' => json_encode($request->input('stats', []), JSON_THROW_ON_ERROR),
                    'proof_image' => $request->input('proof_image'),
                ]);
                DB::table('users')->where('id', $user['id'])->update(['submission_status' => 'Submitted']);

                return $resultId;
            });
        } catch (QueryException) {
            return response()->json(['error' => 'Failed to submit result'], 400);
        }

        if ($resultId === '') {
            return response()->json(['error' => 'Results already submitted. Contact manager to unlock.'], 403);
        }
        SessionCache::forgetUser((string) $user['id']);

        return response()->json(['data' => DB::table('results')->where('id', $resultId)->first()], 201);
    }

    public function subscription(Request $request): JsonResponse
    {
        $managerId = $this->managerId($this->currentUser($request));
        $sub = DB::table('subscriptions')->where('manager_id', $managerId)->first();
        if (! $sub) {
            $id = (string) Str::uuid();
            DB::table('subscriptions')->insert(['id' => $id, 'manager_id' => $managerId, 'plan' => 'free', 'status' => 'trial']);
            $sub = DB::table('subscriptions')->where('id', $id)->first();
        }

        return response()->json(['data' => $sub]);
    }

    public function upgradeSubscription(Request $request): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $managerId = $this->managerId($this->currentUser($request));
        if (($data['plan'] ?? null) === 'free') {
            DB::table('subscriptions')->where('manager_id', $managerId)->update([
                'plan' => 'free',
                'status' => 'trial',
                'trial_started_at' => now(),
                'trial_expires_at' => now()->addDays(14),
            ]);

            return response()->json(['data' => DB::table('subscriptions')->where('manager_id', $managerId)->first()]);
        }
        if (! ($data['phoneNumber'] ?? null)) {
            return response()->json(['error' => 'Phone number required for payment'], 400);
        }

        return response()->json(['message' => 'Initiate M-Pesa payment first'], 400);
    }

    public function activateSubscription(Request $request): JsonResponse
    {
        $managerId = $this->managerId($this->currentUser($request));
        $subscription = DB::table('subscriptions')->where('manager_id', $managerId)->first();
        if ($subscription === null || ! $subscription->payment_confirmed) {
            return response()->json(['error' => 'Payment not confirmed'], 400);
        }
        DB::table('subscriptions')->where('id', $subscription->id)->update([
            'plan' => $subscription->pending_plan,
            'status' => 'active',
            'activated_at' => now(),
            'expires_at' => now()->addYear(),
            'pending_payment' => false,
            'pending_plan' => null,
            'checkout_request_id' => null,
            'payment_phone' => null,
            'payment_confirmed' => false,
        ]);

        return response()->json(['data' => DB::table('subscriptions')->where('id', $subscription->id)->first()]);
    }

    public function paymentHistory(Request $request): JsonResponse
    {
        $rows = DB::table('payment_history')->where('manager_id', $this->managerId($this->currentUser($request)))->orderByDesc('created_at')->get();

        return response()->json(['data' => $rows]);
    }

    public function managers(): JsonResponse
    {
        return response()->json(['data' => DB::table('users')->where('role', 'manager')->select('id', 'email', 'name', 'role', 'status', 'created_at')->orderBy('name')->get()]);
    }

    /** @return array{int, int} */
    private function pagination(Request $request): array
    {
        return [max(1, min((int) $request->query('limit', 20), (int) config('app.max_page_size', 100))), max(0, (int) $request->query('offset', 0))];
    }

    /** @return array{total: int, limit: int, offset: int, has_next: bool} */
    private function page(int $total, int $limit, int $offset): array
    {
        return ['total' => $total, 'limit' => $limit, 'offset' => $offset, 'has_next' => $offset + $limit < $total];
    }

    /** @return array<string, mixed> */
    private function currentUser(Request $request): array
    {
        return (array) $request->attributes->get('current_user', []);
    }

    /** @param array<string, mixed> $user */
    private function managerId(array $user): string
    {
        return (string) ($user['role'] === 'manager' ? $user['id'] : ($user['manager_id'] ?? $user['id']));
    }
}
