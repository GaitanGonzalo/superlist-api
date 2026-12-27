<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyControlPanelRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\SignsControlPanelRequests;
use Tests\TestCase;

class ControlPanelAuthMiddlewareTest extends TestCase
{
    use SignsControlPanelRequests;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        Route::middleware(['throttle:control_panel', 'control.panel'])
            ->match(['get', 'post'], '/api/control/v1/_middleware-probe', function (Request $request) {
                return response()->json([
                    'success' => true,
                    'message' => 'OK',
                    'data' => [
                        'actor' => $request->attributes->get('control_actor'),
                    ],
                ]);
            });
    }

    public function test_fails_closed_when_hmac_secret_is_not_configured(): void
    {
        $this->configureControlPanel(['hmac_secret' => '']);

        $response = $this->controlGet('/api/control/v1/_middleware-probe');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'errors' => [
                    'error' => 'Unauthorized',
                    'statusCode' => 401,
                ],
            ]);
    }

    public function test_accepts_valid_hmac_signed_request(): void
    {
        $this->configureControlPanel();

        $response = $this->controlPost('/api/control/v1/_middleware-probe', ['ping' => 'pong'], 'ops@encoding.dev');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'actor' => 'ops@encoding.dev',
                ],
            ]);
    }

    public function test_rejects_invalid_signature(): void
    {
        $this->configureControlPanel();

        $response = $this->controlPost(
            '/api/control/v1/_middleware-probe',
            ['ping' => 'pong'],
            'ops@encoding.dev',
            [VerifyControlPanelRequest::HEADER_SIGNATURE => str_repeat('a', 64)]
        );

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'errors' => [
                    'error' => 'Unauthorized',
                    'statusCode' => 401,
                ],
            ]);
    }

    public function test_rejects_replayed_nonce(): void
    {
        $this->configureControlPanel();
        $nonce = 'fixed-replay-nonce-001';
        $headers = $this->controlPanelHeaders('GET', '/api/control/v1/_middleware-probe', null, 'ops@encoding.dev', null, $nonce);

        $this->withHeaders($headers)->get('/api/control/v1/_middleware-probe')->assertStatus(200);
        $this->withHeaders($headers)->get('/api/control/v1/_middleware-probe')
            ->assertStatus(401)
            ->assertJson(['success' => false]);
    }

    public function test_rejects_expired_timestamp(): void
    {
        $this->configureControlPanel(['timestamp_tolerance' => 60]);
        $expiredTs = (string) (time() - 120);
        $headers = $this->controlPanelHeaders('GET', '/api/control/v1/_middleware-probe', null, 'ops@encoding.dev', $expiredTs);

        $this->withHeaders($headers)->get('/api/control/v1/_middleware-probe')
            ->assertStatus(401)
            ->assertJson(['success' => false]);
    }

    public function test_rejects_non_allowlisted_ip_with_403(): void
    {
        $this->configureControlPanel(['allowed_ips' => ['10.0.0.5']]);

        $response = $this->controlGet('/api/control/v1/_middleware-probe');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'errors' => [
                    'error' => 'Forbidden',
                    'statusCode' => 403,
                ],
            ]);
    }
}
