<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'code', 'status'])]
class Tenant extends Model
{
    use HasFactory;

    public const STATUSES = ['active', 'suspended'];

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public static function defaultId(): int
    {
        return once(fn () => (int) static::where('is_default', true)->value('id'));
    }

    public static function findActiveByCode(?string $code): ?Tenant
    {
        if ($code === null || trim($code) === '') {
            return null;
        }

        $tenant = static::where('code', strtolower(trim($code)))->first();

        return $tenant?->isActive() ? $tenant : null;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
