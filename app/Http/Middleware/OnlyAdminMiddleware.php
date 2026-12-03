<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class OnlyAdminMiddleware
{
    /**
     * Handle an incoming request (fail-closed).
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'No autenticado',
                    'errors' => [
                        'error' => 'Unauthorized',
                        'statusCode' => 401,
                    ],
                ], 401);
            }

            if (!$user->isAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Acceso restringido a administradores',
                    'errors' => [
                        'error' => 'Forbidden',
                        'statusCode' => 403,
                    ],
                ], 403);
            }
        } catch (\Throwable $th) {
            Log::error('Error MW-002 in OnlyAdminMiddleware: ' . $th->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Acceso denegado',
                'errors' => [
                    'error' => 'Forbidden',
                    'statusCode' => 403,
                ],
            ], 403);
        }

        return $next($request);
    }
}
