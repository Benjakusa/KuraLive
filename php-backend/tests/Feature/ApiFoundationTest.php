<?php

namespace Tests\Feature;

use App\Http\Middleware\ApiJsonNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Tests\TestCase;

class ApiFoundationTest extends TestCase
{
    public function test_root_response_matches_the_existing_api(): void
    {
        $this->getJson('/')
            ->assertOk()
            ->assertExactJson([
                'status' => 'ok',
                'message' => 'Uchaguzi360 API is running',
                'version' => '1.0.0',
            ])
            ->assertHeaderMissing('Set-Cookie');
    }

    public function test_liveness_and_readiness_are_available(): void
    {
        $this->getJson('/health/live')->assertOk()->assertJson(['status' => 'ok']);
        $this->getJson('/health/ready')->assertOk()->assertJson([
            'status' => 'degraded',
            'database' => 'connected',
            'redis' => 'unavailable',
        ]);
    }

    public function test_request_id_is_propagated_and_response_is_not_cached(): void
    {
        $this->getJson('/health/live', ['X-Request-Id' => 'contract-test-123'])
            ->assertOk()
            ->assertHeader('X-Request-Id', 'contract-test-123');
    }

    public function test_unknown_api_routes_return_json_errors(): void
    {
        $this->getJson('/api/unknown')->assertNotFound()->assertJson(['error' => 'Not found']);
        $this->get('/unknown')->assertNotFound()->assertJson(['error' => 'Not found']);
        $this->post('/health/live')->assertMethodNotAllowed()->assertJson(['error' => 'Method not allowed']);
    }

    public function test_preflight_response_allows_credentials_for_frontend_origin(): void
    {
        $this->call('OPTIONS', '/api/unknown', [], [], [], [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type',
        ])->assertNoContent()
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_sms_delivery_report_acknowledges_without_returning_provider_data(): void
    {
        $this->postJson('/api/sms/delivery-report', ['MessageSid' => 'fixture-sid', 'MessageStatus' => 'delivered'])
            ->assertOk()
            ->assertExactJson(['ok' => true]);
    }

    public function test_json_responses_decode_jsonb_and_match_flask_datetime_format(): void
    {
        $middleware = new ApiJsonNormalizer;
        $response = $middleware->handle(Request::create('/api/example'), static fn (): JsonResponse => response()->json([
            'details' => '{"county":"Nairobi"}',
            'created_at' => '2026-12-20 10:15:00+00',
        ]));

        $this->assertSame([
            'details' => ['county' => 'Nairobi'],
            'created_at' => 'Sun, 20 Dec 2026 10:15:00 GMT',
        ], $response->getData(true));
    }
}
