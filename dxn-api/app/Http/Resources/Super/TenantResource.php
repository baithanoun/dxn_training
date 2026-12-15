<?php

namespace App\Http\Resources\Super;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TenantResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'status' => $this->status,
            'isDefault' => (bool) $this->is_default,
            'logoUrl' => Setting::get('logo_url', null, (int) $this->id),
            'brandPrimaryColor' => Setting::get('brand_primary_color', null, (int) $this->id),
            'brandSecondaryColor' => Setting::get('brand_secondary_color', null, (int) $this->id),
            'usersCount' => User::withoutGlobalScopes()->where('tenant_id', $this->id)->count(),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
