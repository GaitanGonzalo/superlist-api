<?php

namespace Tests\Feature;

use App\Http\Middleware\OnlyAdminMiddleware;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ApiSecurityAndHealthTest extends TestCase
{
    public function test_status_endpoints_return_minimal_public_health_json(): void
    {
        foreach (['/status', '/api/status', '/'] as $uri) {
            $response = $this->get($uri);

            $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'status' => 'OK',
                    'data' => [
                        'service' => 'Super List App API',
                        'version' => '1.0.0',
                        'status' => 'healthy',
                        'database' => 'ok',
                    ],
                ])
                ->assertJsonStructure([
                    'success',
                    'status',
                    'data' => ['service', 'version', 'status', 'database', 'timestamp'],
                ])
                ->assertJsonMissingPath('exception')
                ->assertJsonMissingPath('file')
                ->assertJsonMissingPath('line')
                ->assertJsonMissingPath('trace');

            $response->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Referrer-Policy', 'no-referrer')
                ->assertHeaderMissing('X-Powered-By');
        }
    }

    public function test_status_returns_503_degraded_without_leaking_db_error_when_database_fails(): void
    {
        $originalDefault = config('database.default');
        config([
            'database.connections.broken_health_check' => [
                'driver' => 'sqlite',
                'database' => '/nonexistent_dir_10_0_0_99/invalid_db.sqlite',
                'prefix' => '',
            ],
            'database.default' => 'broken_health_check',
        ]);

        try {
            $response = $this->get('/status');
        } finally {
            DB::purge('broken_health_check');
            config(['database.default' => $originalDefault]);
        }

        $response->assertStatus(503)
            ->assertJson([
                'success' => false,
                'status' => 'degraded',
                'data' => [
                    'service' => 'Super List App API',
                    'status' => 'degraded',
                    'database' => 'unavailable',
                ],
            ]);

        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        $this->assertStringNotContainsString('nonexistent_dir_10_0_0_99', $response->getContent());
        $this->assertStringNotContainsString('invalid_db.sqlite', $response->getContent());
    }

    public function test_default_laravel_html_up_route_is_not_exposed(): void
    {
        $response = $this->get('/up');

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Recurso no encontrado',
                'errors' => [
                    'error' => 'Not Found',
                    'statusCode' => 404,
                ],
            ]);

        $this->assertStringNotContainsString('Application up', $response->getContent());
    }

    public function test_404_405_and_500_never_leak_stack_traces_even_when_app_debug_is_true(): void
    {
        config(['app.debug' => true]);

        // 404 on unmapped root and api paths
        foreach (['/route-that-does-not-exist', '/api/route-that-does-not-exist'] as $uri) {
            $notFound = $this->get($uri);
            $notFound->assertStatus(404)
                ->assertExactJson([
                    'success' => false,
                    'message' => 'Recurso no encontrado',
                    'errors' => [
                        'error' => 'Not Found',
                        'statusCode' => 404,
                    ],
                ]);
        }

        // 405 Method Not Allowed on POST-only endpoint
        $methodNotAllowed = $this->get('/api/login');
        $methodNotAllowed->assertStatus(405)
            ->assertExactJson([
                'success' => false,
                'message' => 'Método HTTP no permitido',
                'errors' => [
                    'error' => 'Method Not Allowed',
                    'statusCode' => 405,
                ],
            ]);

        // 500 Unhandled exception
        Route::get('/api/_test-internal-error', function () {
            throw new RuntimeException('SENSITIVE_SECRET_PATH_/home/u589036969/secret');
        });

        $serverError = $this->get('/api/_test-internal-error');
        $serverError->assertStatus(500)
            ->assertExactJson([
                'success' => false,
                'message' => 'Error interno del servidor',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500,
                ],
            ]);

        $this->assertStringNotContainsString('SENSITIVE_SECRET_PATH', $serverError->getContent());
        $this->assertStringNotContainsString('u589036969', $serverError->getContent());
    }

    public function test_refresh_endpoint_does_not_leak_raw_jwt_exception_messages(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer malformed.token.value')
            ->post('/api/refresh');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'error' => 'Could not refresh token',
                'message' => 'No se pudo renovar el token de autenticación',
            ]);

        $this->assertStringNotContainsString('Wrong number of segments', $response->getContent());
        $this->assertStringNotContainsString('Tymon', $response->getContent());
    }

    public function test_only_admin_middleware_fails_closed(): void
    {
        $middleware = new OnlyAdminMiddleware();
        $handlerReached = false;
        $next = function () use (&$handlerReached) {
            $handlerReached = true;
            return response()->json(['ok' => true], 200);
        };

        // 1. No authenticated user -> 401 and handler NOT reached
        $unauthRequest = Request::create('/api/admin-check', 'GET');
        $unauthResponse = $middleware->handle($unauthRequest, $next);
        $this->assertSame(401, $unauthResponse->getStatusCode());
        $this->assertFalse($handlerReached);

        // 2. Standard user -> 403 and handler NOT reached
        $standardUser = new User(['role_id' => 1]);
        $stdRequest = Request::create('/api/admin-check', 'GET');
        $stdRequest->setUserResolver(fn () => $standardUser);
        $stdResponse = $middleware->handle($stdRequest, $next);
        $this->assertSame(403, $stdResponse->getStatusCode());
        $this->assertFalse($handlerReached);

        // 3. Throwing user resolver -> fail-closed 403 and handler NOT reached
        $brokenRequest = Request::create('/api/admin-check', 'GET');
        $brokenRequest->setUserResolver(function () {
            throw new RuntimeException('Unexpected user lookup failure');
        });
        $brokenResponse = $middleware->handle($brokenRequest, $next);
        $this->assertSame(403, $brokenResponse->getStatusCode());
        $this->assertFalse($handlerReached);

        // 4. Admin user -> 200 and handler IS reached
        $adminUser = new User(['role_id' => 3]);
        $adminRequest = Request::create('/api/admin-check', 'GET');
        $adminRequest->setUserResolver(fn () => $adminUser);
        $adminResponse = $middleware->handle($adminRequest, $next);
        $this->assertSame(200, $adminResponse->getStatusCode());
        $this->assertTrue($handlerReached);
    }
}
