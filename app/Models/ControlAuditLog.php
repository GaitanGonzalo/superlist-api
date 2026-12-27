<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ControlAuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'control_audit_logs';

    protected $fillable = [
        'actor',
        'action',
        'target_type',
        'target_id',
        'reason',
        'ip_address',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
