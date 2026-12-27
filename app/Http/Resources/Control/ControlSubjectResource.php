<?php

namespace App\Http\Resources\Control;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ControlSubjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $fullName = trim(((string) ($this->name ?? '')) . ' ' . ((string) ($this->last_name ?? '')));

        return [
            'id' => $this->id,
            'type' => 'user',
            'name' => $fullName !== '' ? $fullName : (string) $this->email,
            'email' => $this->email,
            'role_id' => $this->role_id,
            'role_name' => $this->role_name,
            'subscription_status' => $this->relationLoaded('latestSubscription')
                ? $this->latestSubscription?->status
                : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
