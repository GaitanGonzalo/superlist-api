<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Control Panel M2M Authentication (ENCODING_PANEL)
    |--------------------------------------------------------------------------
    |
    | Fail-closed configuration: if key_id or hmac_secret is empty, all
    | requests to /api/control/v1/* are rejected.
    |
    */

    'key_id' => env('CONTROL_PANEL_KEY_ID', ''),

    'hmac_secret' => env('CONTROL_PANEL_HMAC_SECRET', ''),

    'allowed_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CONTROL_PANEL_ALLOWED_IPS', ''))
    ))),

    'timestamp_tolerance' => (int) env('CONTROL_PANEL_TIMESTAMP_TOLERANCE', 60),

    'nonce_ttl' => (int) env('CONTROL_PANEL_NONCE_TTL', 120),

    'rate_limit_per_minute' => (int) env('CONTROL_PANEL_RATE_LIMIT', 120),

    'app_name' => env('CONTROL_PANEL_APP_NAME', env('APP_NAME', 'Super List App API')),

    'version' => env('CONTROL_PANEL_APP_VERSION', '1.0.0'),
];
