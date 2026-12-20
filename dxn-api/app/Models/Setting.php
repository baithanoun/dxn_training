<?php

namespace App\Models;

use App\Support\CurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    /** Keys shared by all tenants (single app), always read/written on the default tenant. */
    public const GLOBAL_KEYS = ['app_download_url', 'app_version'];

    public const DEFAULTS = [
        'app_name' => 'حكاية تميّز',
        'team_name' => 'حكاية تميّز',
        'team_tagline' => 'لأن كل طموح يستحق أن يُروى!',
        'team_bio' => 'في حكاية تميّز، نجمع بين ثقافة الحياة الصحية مع DXN وقوة العمل الجماعي الذكي عبر الإنترنت. نوفّر بيئة تدريبية داعمة ترافق كل متدرب ومتدربة من البداية حتى الاحتراف، لبناء مشروع خاص بمرونة تامة، ولتصبح كل حكاية قادمة حكاية تميّز.',
        'team_welcome' => 'أهلاً بك في عائلتك الثانية.. رحلتك نحو التميّز تبدأ الآن!',
        'app_download_url' => null,
        'app_version' => '1.2.2',
        'default_language' => 'ar',
        'maintenance_mode' => false,
        'xp_lesson_default' => 20,
        'hearts_default' => 3,
        'heart_refill_hours' => 4,
        'streak_reminder_days' => 2,
        'xp_first_try_multiplier' => 1.5,
        'xp_replay_ratio' => 0.25,
        'session_minutes' => 60,
        'quiz_rate_limit_per_minute' => 10,
        'analytics_retention_days' => 180,
        'requires_member_id' => true,
        'unlock_mode' => 'sequential',
        'review_enabled' => true,
        'review_session_size' => 8,
        'logo_url' => null,
        'brand_primary_color' => null,
        'brand_secondary_color' => null,
    ];

    protected $fillable = ['tenant_id', 'key', 'value'];

    protected $casts = [
        'value' => 'json',
    ];

    protected static function booted(): void
    {
        // Safety net for direct creates (seeders/tests): fill the tenant like put() does.
        static::creating(function (self $setting) {
            if ($setting->tenant_id === null) {
                $setting->tenant_id = self::resolveTenantId($setting->key, null);
            }
        });

        // Invalidate the rows cache of the changed tenant whenever a row changes.
        static::saved(fn (self $setting) => Cache::forget(self::cacheKey((int) $setting->tenant_id)));
        static::deleted(fn (self $setting) => Cache::forget(self::cacheKey((int) $setting->tenant_id)));
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    private static function cacheKey(int $tenantId): string
    {
        return "settings:rows:{$tenantId}";
    }

    private static function resolveTenantId(string $key, ?int $tenantId): int
    {
        if (in_array($key, self::GLOBAL_KEYS, true)) {
            return Tenant::defaultId();
        }

        return $tenantId ?? app(CurrentTenant::class)->idOrDefault();
    }

    /** @return array<string, mixed> stored rows of one tenant as key => decoded value */
    private static function rowsFor(int $tenantId): array
    {
        return Cache::rememberForever(self::cacheKey($tenantId), function () use ($tenantId): array {
            return static::query()
                ->where('tenant_id', $tenantId)
                ->get(['key', 'value'])
                ->mapWithKeys(fn (self $setting): array => [$setting->key => $setting->value])
                ->all();
        });
    }

    /**
     * Every setting stored for a tenant, with global keys always taken from the
     * default tenant.
     *
     * @return array<string, mixed>
     */
    public static function values(?int $tenantId = null): array
    {
        $resolved = $tenantId ?? app(CurrentTenant::class)->idOrDefault();
        $defaultId = Tenant::defaultId();
        $defaultRows = self::rowsFor($defaultId);
        $ownRows = $resolved === $defaultId ? $defaultRows : self::rowsFor($resolved);

        // Tenants never inherit another tenant's rows (maintenance, logo, limits...):
        // unset keys fall back to DEFAULTS via get(); only GLOBAL_KEYS come from the default tenant.
        $merged = $ownRows;
        foreach (self::GLOBAL_KEYS as $key) {
            if (array_key_exists($key, $defaultRows)) {
                $merged[$key] = $defaultRows[$key];
            } else {
                unset($merged[$key]);
            }
        }

        return $merged;
    }

    public static function get(string $key, mixed $default = null, ?int $tenantId = null): mixed
    {
        $values = self::values(self::resolveTenantId($key, $tenantId));

        return array_key_exists($key, $values) ? $values[$key] : $default;
    }

    public static function put(string $key, mixed $value, ?int $tenantId = null): void
    {
        static::query()->updateOrCreate(
            ['tenant_id' => self::resolveTenantId($key, $tenantId), 'key' => $key],
            ['value' => $value]
        );
    }
}
