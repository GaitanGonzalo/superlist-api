<?php

namespace App\Http\Resources\Control;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ControlSubscriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $this->relationLoaded('user') ? $this->user : null;
        $fullName = $user
            ? trim(((string) ($user->name ?? '')) . ' ' . ((string) ($user->last_name ?? '')))
            : '';

        return [
            'id' => $this->id,
            'plan_code' => $this->plan_code,
            'status' => $this->status,
            'is_effectively_active' => $this->isEffectivelyActive(),
            'started_at' => $this->started_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'revoke_reason' => $this->revoke_reason,
            'revoked_by' => $this->revoked_by,
            'provider' => $this->provider,
            'external_ref' => $this->external_ref,
            'subject' => $user ? [
                'id' => $user->id,
                'type' => 'user',
                'name' => $fullName !== '' ? $fullName : (string) $user->email,
                'email' => $user->email,
            ] : [
                'id' => $this->user_id,
                'type' => 'user',
                'name' => null,
                'email' => null,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
