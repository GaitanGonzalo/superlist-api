<?php

namespace App\Services\Control;

use App\Models\ControlAuditLog;

class ControlAuditService
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $actor,
        string $action,
        string $targetType,
        string|int $targetId,
        ?string $reason = null,
        ?string $ipAddress = null,
        array $metadata = [],
    ): ControlAuditLog {
        return ControlAuditLog::create([
            'actor' => $actor,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => (string) $targetId,
            'reason' => $reason,
            'ip_address' => $ipAddress,
            'metadata' => empty($metadata) ? null : $metadata,
            'created_at' => now(),
        ]);
    }
}
