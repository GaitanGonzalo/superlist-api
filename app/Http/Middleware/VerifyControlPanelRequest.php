<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class VerifyControlPanelRequest
{
    public const HEADER_KEY_ID = 'X-Control-Key-Id';
    public const HEADER_TIMESTAMP = 'X-Control-Timestamp';
    public const HEADER_NONCE = 'X-Control-Nonce';
    public const HEADER_SIGNATURE = 'X-Control-Signature';
    public const HEADER_ACTOR = 'X-Control-Actor';

    /**
     * Handle an incoming M2M control plane request (fail-closed).
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $configuredKeyId = (string) config('control_panel.key_id', '');
        $secret = (string) config('control_panel.hmac_secret', '');

        // Fail closed if M2M credentials are not configured
        if ($configuredKeyId === '' || $secret === '') {
            return $this->unauthorized('Control plane authentication is not configured.');
        }

        // Optional IP allowlist check
        $allowedIps = (array) config('control_panel.allowed_ips', []);
        if (!empty($allowedIps) && !in_array((string) $request->ip(), $allowedIps, true)) {
            return response()->json([
                'success' => false,
                'message' => 'IP no autorizada para el canal de control.',
                'errors' => [
                    'error' => 'Forbidden',
                    'statusCode' => 403,
                ],
            ], 403);
        }

        $keyId = trim((string) $request->header(self::HEADER_KEY_ID, ''));
        $timestamp = trim((string) $request->header(self::HEADER_TIMESTAMP, ''));
        $nonce = trim((string) $request->header(self::HEADER_NONCE, ''));
        $signature = trim((string) $request->header(self::HEADER_SIGNATURE, ''));
        $actor = trim((string) $request->header(self::HEADER_ACTOR, ''));

        if ($keyId === '' || $timestamp === '' || $nonce === '' || $signature === '' || $actor === '') {
            return $this->unauthorized('Faltan encabezados obligatorios de autenticación M2M.');
        }

        if (!hash_equals($configuredKeyId, $keyId)) {
            return $this->unauthorized('Identificador de clave M2M inválido.');
        }

        if (!ctype_digit($timestamp)) {
            return $this->unauthorized('Marca de tiempo M2M inválida.');
        }

        $tolerance = max(1, (int) config('control_panel.timestamp_tolerance', 60));
        if (abs(time() - (int) $timestamp) > $tolerance) {
            return $this->unauthorized('La solicitud M2M expiró fuera de la ventana de tolerancia.');
        }

        $expectedSignature = self::buildSignature(
            method: $request->method(),
            path: '/' . ltrim($request->path(), '/'),
            queryString: $request->getQueryString(),
            timestamp: $timestamp,
            nonce: $nonce,
            actor: $actor,
            rawBody: (string) $request->getContent(),
            secret: $secret,
        );

        if (!hash_equals($expectedSignature, strtolower($signature))) {
            return $this->unauthorized('Firma HMAC-SHA256 inválida.');
        }

        $nonceTtl = max(120, (int) config('control_panel.nonce_ttl', 120));
        $cacheKey = 'control_panel:nonce:' . hash('sha256', $keyId . ':' . $nonce);

        if (!Cache::add($cacheKey, true, $nonceTtl)) {
            return $this->unauthorized('Nonce M2M ya utilizado (posible replay).');
        }

        $request->attributes->set('control_actor', $actor);

        return $next($request);
    }

    public static function buildSignature(
        string $method,
        string $path,
        ?string $queryString,
        string $timestamp,
        string $nonce,
        string $actor,
        string $rawBody,
        string $secret,
    ): string {
        $normalizedMethod = strtoupper($method);
        $normalizedPath = '/' . ltrim($path, '/');
        $normalizedQuery = '';

        if ($queryString !== null && $queryString !== '') {
            parse_str($queryString, $params);
            ksort($params);
            $normalizedQuery = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        }

        $target = $normalizedQuery !== ''
            ? $normalizedPath . '?' . $normalizedQuery
            : $normalizedPath;

        $bodyHash = hash('sha256', $rawBody);

        $canonical = implode("\n", [
            $normalizedMethod,
            $target,
            $timestamp,
            $nonce,
            $actor,
            $bodyHash,
        ]);

        return hash_hmac('sha256', $canonical, $secret);
    }

    private function unauthorized(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => [
                'error' => 'Unauthorized',
                'statusCode' => 401,
            ],
        ], 401);
    }
}
