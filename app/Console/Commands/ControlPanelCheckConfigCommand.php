<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ControlPanelCheckConfigCommand extends Command
{
    protected $signature = 'control-panel:check-config';

    protected $description = 'Verify ENCODING_PANEL M2M configuration and detect stale Laravel config cache without exposing secrets';

    public function handle(): int
    {
        $keyId = (string) config('control_panel.key_id', '');
        $secret = (string) config('control_panel.hmac_secret', '');
        $allowedIps = (array) config('control_panel.allowed_ips', []);
        $tolerance = (int) config('control_panel.timestamp_tolerance', 60);
        $isCached = $this->laravel->configurationIsCached();

        $this->line('Control Panel M2M Configuration Check:');
        $this->line('  Config cached : ' . ($isCached ? 'YES (bootstrap/cache/config.php)' : 'NO'));
        $this->line('  key_id        : ' . ($keyId !== '' ? $keyId : '<EMPTY>'));
        $this->line('  hmac_secret   : ' . ($secret !== '' ? '<SET (' . strlen($secret) . ' bytes)>' : '<EMPTY>'));
        $this->line('  allowed_ips   : ' . (empty($allowedIps) ? '<ANY>' : implode(', ', $allowedIps)));
        $this->line('  tolerance     : ' . $tolerance . 's');

        if ($keyId !== '' && $secret !== '') {
            $this->info('OK: Control plane M2M authentication is configured.');

            return self::SUCCESS;
        }

        $this->error('FAIL-CLOSED: Control plane M2M authentication is NOT configured (key_id or hmac_secret is empty).');

        $envPath = base_path('.env');
        if ($isCached && is_readable($envPath)) {
            $envContent = (string) @file_get_contents($envPath);
            $envHasKey = (bool) preg_match('/^CONTROL_PANEL_KEY_ID=.+$/m', $envContent);
            $envHasSecret = (bool) preg_match('/^CONTROL_PANEL_HMAC_SECRET=.+$/m', $envContent);

            if ($envHasKey || $envHasSecret) {
                $this->warn('Detected CONTROL_PANEL_* values in .env while config cache is active and stale.');
                $this->warn('Run: php artisan optimize:clear && php artisan config:cache');
            }
        }

        return self::FAILURE;
    }
}
