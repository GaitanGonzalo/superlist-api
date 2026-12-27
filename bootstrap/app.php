<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        then: function () {
            Route::group([], base_path('routes/web.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'jwt_cookies' => \App\Http\Middleware\JwtCookieMiddleware::class,
            'jwt_auth' => \App\Http\Middleware\ValidationJWTMiddleware::class,
            'admin' => \App\Http\Middleware\OnlyAdminMiddleware::class,
            'control.panel' => \App\Http\Middleware\VerifyControlPanelRequest::class,
        ]);
        $middleware->append(\App\Http\Middleware\ForceJsonResponse::class);
        $middleware->append(\App\Http\Middleware\SecurityHeadersMiddleware::class);
        $middleware->group('api', [
            \App\Http\Middleware\JwtCookieMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request, \Throwable $e) => true);

        $exceptions->render(function (ValidationException $e, Request $request) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], $e->status);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            return response()->json([
                'success' => false,
                'message' => 'No autenticado',
                'errors' => [
                    'error' => 'Unauthorized',
                    'statusCode' => 401,
                ],
            ], 401);
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) {
            return response()->json([
                'success' => false,
                'message' => 'Acceso denegado',
                'errors' => [
                    'error' => 'Forbidden',
                    'statusCode' => 403,
                ],
            ], 403);
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            return response()->json([
                'success' => false,
                'message' => 'Recurso no encontrado',
                'errors' => [
                    'error' => 'Not Found',
                    'statusCode' => 404,
                ],
            ], 404);
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            return response()->json([
                'success' => false,
                'message' => 'Método HTTP no permitido',
                'errors' => [
                    'error' => 'Method Not Allowed',
                    'statusCode' => 405,
                ],
            ], 405);
        });

        $exceptions->render(function (TooManyRequestsHttpException $e, Request $request) {
            return response()->json([
                'success' => false,
                'message' => 'Demasiadas solicitudes',
                'errors' => [
                    'error' => 'Too Many Requests',
                    'statusCode' => 429,
                ],
            ], 429);
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            $statusCode = $e->getStatusCode();
            return response()->json([
                'success' => false,
                'message' => $statusCode >= 500 ? 'Error interno del servidor' : 'Error en la solicitud',
                'errors' => [
                    'error' => $statusCode >= 500 ? 'Internal Server Error' : 'HTTP Error',
                    'statusCode' => $statusCode,
                ],
            ], $statusCode);
        });

        $exceptions->render(function (\Throwable $e, Request $request) {
            Log::error('Unhandled API exception: ' . $e->getMessage(), [
                'exception' => get_class($e),
                'path' => $request->path(),
                'method' => $request->method(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error interno del servidor',
                'errors' => [
                    'error' => 'Internal Server Error',
                    'statusCode' => 500,
                ],
            ], 500);
        });
    })->create();
