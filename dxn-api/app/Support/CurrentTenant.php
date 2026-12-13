<?php

namespace App\Support;

use App\Models\Tenant;

class CurrentTenant
{
    private ?int $tenantId = null;

    public function id(): ?int
    {
        return $this->tenantId;
    }

    public function set(?int $id): void
    {
        $this->tenantId = $id;
    }

    public function idOrDefault(): int
    {
        return $this->tenantId ?? Tenant::defaultId();
    }
}
