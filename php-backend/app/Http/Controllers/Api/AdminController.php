<?php

namespace App\Http\Controllers\Api;

use App\Services\SessionCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController
{
    private const USER_COLUMNS = 'id, email, name, role, status, station_id, permissions, submission_status, manager_id, force_password_reset, created_at';

    /** @var array<string, string> */
    private const TABLE_COLUMNS = [
        'users' => self::USER_COLUMNS,
        'stations' => 'id, name, county, constituency, ward, code, registered_voters, location, agent_id, manager_id, created_at',
        'results' => 'id, station_id, agent_id, manager_id, station_name, agent_name, timestamp, created_at',
        'elections' => 'id, manager_id, created_at',
        'subscriptions' => 'id, manager_id, plan, status, trial_started_at, trial_expires_at, activated_at, expires_at, pending_payment, pending_plan, payment_phone, payment_confirmed, created_at, updated_at',
        'payment_history' => 'id, manager_id, amount, plan, payment_method, phone, status, created_at',
    ];

    public function stats(): JsonResponse
    {
        $managerStats = DB::table('users')->selectRaw("COUNT(*) FILTER (WHERE role = 'manager') AS total_clients, COUNT(*) FILTER (WHERE role = 'manager' AND status = 'Active') AS active_users, COUNT(*) FILTER (WHERE role = 'manager' AND status <> 'Active') AS inactive_users")->first();
        $stationCount = DB::table('stations')->count();
        $resultCount = DB::table('results')->count();
        $subscriptionCount = DB::table('subscriptions')->count();

        return response()->json([
            'profiles' => DB::table('users')->selectRaw(self::USER_COLUMNS)->orderByDesc('created_at')->limit(10)->get(),
            'stations_count' => $stationCount,
            'results_count' => $resultCount,
            'subscriptions' => DB::table('subscriptions')->selectRaw(self::TABLE_COLUMNS['subscriptions'])->orderByDesc('created_at')->limit(10)->get(),
            'stats' => [
                'total_clients' => (int) ($managerStats->total_clients ?? 0),
                'active_users' => (int) ($managerStats->active_users ?? 0),
                'inactive_users' => (int) ($managerStats->inactive_users ?? 0),
                'total_stations' => $stationCount,
                'total_results' => $resultCount,
                'total_subscriptions' => $subscriptionCount,
            ],
        ]);
    }

    public function clients(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request);
        $managers = DB::table('users')->where('role', 'manager')->selectRaw(self::USER_COLUMNS)
            ->orderByDesc('created_at')->limit($limit)->offset($offset)->get();
        $ids = $managers->pluck('id')->all();
        if ($ids === []) {
            return response()->json(['data' => []]);
        }

        $subscriptions = DB::table('subscriptions')->whereIn('manager_id', $ids)->get()->keyBy('manager_id');
        $agentCounts = DB::table('users')->where('role', 'agent')->whereIn('manager_id', $ids)
            ->select('manager_id')->selectRaw('COUNT(*) AS aggregate_count')->groupBy('manager_id')->pluck('aggregate_count', 'manager_id');
        $electionCounts = DB::table('elections')->whereIn('manager_id', $ids)
            ->select('manager_id')->selectRaw('COUNT(*) AS aggregate_count')->groupBy('manager_id')->pluck('aggregate_count', 'manager_id');

        $data = $managers->map(static function (object $manager) use ($subscriptions, $agentCounts, $electionCounts): array {
            return [
                ...(array) $manager,
                'subscription' => $subscriptions->get($manager->id),
                'agentsCount' => (int) $agentCounts->get($manager->id, 0),
                'electionsCount' => (int) $electionCounts->get($manager->id, 0),
            ];
        });

        return response()->json(['data' => $data]);
    }

    public function updateClient(Request $request, string $clientId): JsonResponse
    {
        $data = $request->json()->all();
        if ($data === []) {
            return response()->json(['error' => 'Request body required'], 400);
        }
        $values = array_intersect_key($data, array_flip(['name', 'role', 'status', 'station_id', 'permissions']));
        if ($values !== []) {
            DB::table('users')->where('id', $clientId)->update($values);
            if (array_intersect(['role', 'status', 'station_id', 'permissions'], array_keys($values)) !== []) {
                SessionCache::forgetUser($clientId);
            }
        }

        return response()->json(['message' => 'Client updated']);
    }

    public function deleteClient(string $clientId): JsonResponse
    {
        SessionCache::forgetUser($clientId);
        DB::transaction(function () use ($clientId): void {
            DB::table('subscriptions')->where('manager_id', $clientId)->delete();
            DB::table('results')->where('manager_id', $clientId)->delete();
            DB::table('stations')->where('manager_id', $clientId)->delete();
            DB::table('elections')->where('manager_id', $clientId)->delete();
            DB::table('users')->where('manager_id', $clientId)->update(['manager_id' => null]);
            DB::table('users')->where('id', $clientId)->delete();
        });

        return response()->json(['message' => 'Client and all related data deleted']);
    }

    public function updateClientStatus(Request $request, string $clientId): JsonResponse
    {
        if (! $request->has('status')) {
            return response()->json(['error' => 'Status is required'], 400);
        }
        if (! in_array($request->input('status'), ['Active', 'Inactive', 'Suspended'], true)) {
            return response()->json(['error' => 'Invalid status value'], 400);
        }
        DB::table('users')->where('id', $clientId)->update(['status' => $request->input('status')]);
        SessionCache::forgetUser($clientId);

        return response()->json(['message' => 'Status updated']);
    }

    public function allProfiles(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request);
        $profiles = DB::table('users')->selectRaw(self::USER_COLUMNS)->orderByDesc('created_at')->limit($limit)->offset($offset)->get();

        return response()->json(['data' => $profiles]);
    }

    public function billing(Request $request): JsonResponse
    {
        [$limit, $offset] = $this->pagination($request);
        $payments = DB::table('payment_history as ph')->leftJoin('users as u', 'u.id', '=', 'ph.manager_id')
            ->select('ph.*', 'u.name as manager_name', 'u.email as manager_email')->orderByDesc('ph.created_at')
            ->limit($limit)->offset($offset)->get();

        return response()->json(['data' => $payments]);
    }

    public function markPaid(string $paymentId): JsonResponse
    {
        DB::table('payment_history')->where('id', $paymentId)->update(['status' => 'Paid']);

        return response()->json(['message' => 'Marked as paid']);
    }

    public function analytics(): JsonResponse
    {
        return response()->json([
            'subscriptions_summary' => DB::table('subscriptions')->select('plan')->selectRaw('COUNT(*) AS count')->groupBy('plan')->get(),
            'payments_summary' => DB::table('payment_history')->select('status')->selectRaw('SUM(amount) AS total_amount')->groupBy('status')->get(),
        ]);
    }

    public function table(Request $request, string $tableName): JsonResponse
    {
        if (! array_key_exists($tableName, self::TABLE_COLUMNS)) {
            return response()->json(['error' => 'Invalid table'], 400);
        }
        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min((int) $request->query('per_page', 100), (int) config('app.max_page_size', 200)));
        $data = DB::table($tableName)->selectRaw(self::TABLE_COLUMNS[$tableName])
            ->orderByRaw('created_at DESC NULLS LAST')->limit($perPage)->offset(($page - 1) * $perPage)->get();

        return response()->json(['data' => $data, 'page' => $page, 'per_page' => $perPage]);
    }

    public function tableCounts(): JsonResponse
    {
        $counts = [];
        foreach (array_keys(self::TABLE_COLUMNS) as $tableName) {
            $counts[$tableName] = DB::table($tableName)->count();
        }

        return response()->json(['counts' => $counts]);
    }

    /** @return array{int, int} */
    private function pagination(Request $request): array
    {
        $limit = max(1, min((int) $request->query('limit', config('app.default_page_size', 50)), (int) config('app.max_page_size', 200)));
        $offset = max(0, (int) $request->query('offset', 0));

        return [$limit, $offset];
    }
}
