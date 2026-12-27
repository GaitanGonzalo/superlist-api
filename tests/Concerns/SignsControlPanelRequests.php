<?php

namespace Tests\Concerns;

use App\Http\Middleware\VerifyControlPanelRequest;
use Illuminate\Support\Str;

trait SignsControlPanelRequests
{
    protected string $controlKeyId = 'encoding-panel-test-key';
    protected string $controlHmacSecret = 'super-secret-control-panel-hmac-key-2026';

    protected function configureControlPanel(array $overrides = []): void
    {
        config()->set('control_panel.key_id', $overrides['key_id'] ?? $this->controlKeyId);
        config()->set('control_panel.hmac_secret', $overrides['hmac_secret'] ?? $this->controlHmacSecret);
        config()->set('control_panel.allowed_ips', $overrides['allowed_ips'] ?? []);
        config()->set('control_panel.timestamp_tolerance', $overrides['timestamp_tolerance'] ?? 60);
        config()->set('control_panel.nonce_ttl', $overrides['nonce_ttl'] ?? 120);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @param  array<string, string>  $headerOverrides
     * @return array<string, string>
     */
    protected function controlPanelHeaders(
        string $method,
        string $uri,
        ?array $payload = null,
        string $actor = 'owner@encoding.dev',
        ?string $timestamp = null,
        ?string $nonce = null,
        array $headerOverrides = [],
    ): array {
        $parsed = parse_url($uri);
        $path = '/' . ltrim($parsed['path'] ?? $uri, '/');
        $query = $parsed['query'] ?? null;
        $rawBody = $payload !== null ? json_encode($payload, JSON_THROW_ON_ERROR) : '';

        $ts = $timestamp ?? (string) time();
        $nc = $nonce ?? (string) Str::uuid();
        $secret = (string) config('control_panel.hmac_secret', $this->controlHmacSecret);
        $keyId = (string) config('control_panel.key_id', $this->controlKeyId);

        $signature = VerifyControlPanelRequest::buildSignature(
            method: $method,
            path: $path,
            queryString: $query,
            timestamp: $ts,
            nonce: $nc,
            actor: $actor,
            rawBody: $rawBody,
            secret: $secret,
        );

        return array_merge([
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            VerifyControlPanelRequest::HEADER_KEY_ID => $keyId,
            VerifyControlPanelRequest::HEADER_TIMESTAMP => $ts,
            VerifyControlPanelRequest::HEADER_NONCE => $nc,
            VerifyControlPanelRequest::HEADER_SIGNATURE => $signature,
            VerifyControlPanelRequest::HEADER_ACTOR => $actor,
        ], $headerOverrides);
    }

    protected function controlGet(string $uri, string $actor = 'owner@encoding.dev', array $headerOverrides = [])
    {
        $headers = $this->controlPanelHeaders('GET', $uri, null, $actor, null, null, $headerOverrides);

        return $this->withHeaders($headers)->get($uri);
    }

    protected function controlPost(string $uri, array $payload = [], string $actor = 'owner@encoding.dev', array $headerOverrides = [])
    {
        $headers = $this->controlPanelHeaders('POST', $uri, $payload, $actor, null, null, $headerOverrides);

        return $this->withHeaders($headers)->postJson($uri, $payload);
    }

    protected function controlPut(string $uri, array $payload = [], string $actor = 'owner@encoding.dev', array $headerOverrides = [])
    {
        $headers = $this->controlPanelHeaders('PUT', $uri, $payload, $actor, null, null, $headerOverrides);

        return $this->withHeaders($headers)->putJson($uri, $payload);
    }
}
