<?php

namespace App\Http\Resources;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tenant = $this->tenant_id === null ? null : $this->tenant;

        return [
            'id' => (string) $this->id,
            'fullName' => $this->name,
            'gender' => $this->gender === null ? null : strtoupper($this->gender),
            'email' => $this->email,
            'phone' => $this->phone,
            'dxnId' => $this->dxn_id,
            'role' => strtoupper($this->role),
            'sponsorId' => $this->sponsor_id === null ? null : (string) $this->sponsor_id,
            'totalXp' => $this->total_xp,
            'currentStreak' => $this->current_streak,
            'hearts' => $this->hearts,
            'gems' => $this->gems,
            'isActive' => $this->is_active,
            'mustChangePassword' => (bool) $this->must_change_password,
            'tenantId' => $this->tenant_id === null ? null : (string) $this->tenant_id,
            'tenantName' => $tenant?->name,
            'tenantCode' => $tenant?->code,
            'tenantIsDefault' => (bool) ($tenant?->is_default ?? false),
            'tenantLogoUrl' => $this->tenant_id === null ? null : Setting::get('logo_url', null, (int) $this->tenant_id),
        ];
    }
}
