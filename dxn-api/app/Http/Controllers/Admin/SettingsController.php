<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Tenant;
use App\Support\CurrentTenant;
use App\Support\LogoPalette;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    private const RULES = [
        'app_name' => 'string|max:100',
        'team_name' => 'string|max:100',
        'team_tagline' => 'nullable|string|max:150',
        'team_bio' => 'nullable|string|max:1000',
        'team_welcome' => 'nullable|string|max:200',
        'app_download_url' => 'nullable|url:https|max:500',
        'app_version' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z.-]+$/'],
        'default_language' => 'in:ar',
        'maintenance_mode' => 'boolean',
        'xp_lesson_default' => 'integer|min:0|max:1000',
        'hearts_default' => 'integer|min:1|max:10',
        'heart_refill_hours' => 'integer|min:1|max:48',
        'streak_reminder_days' => 'integer|min:1|max:30',
        'xp_first_try_multiplier' => 'numeric|min:1|max:3',
        'xp_replay_ratio' => 'numeric|min:0|max:1',
        'session_minutes' => 'integer|min:15|max:1440',
        'quiz_rate_limit_per_minute' => 'integer|min:1|max:120',
        'analytics_retention_days' => 'integer|min:7|max:3650',
        'requires_member_id' => 'boolean',
        'unlock_mode' => 'in:sequential,free',
        'review_enabled' => 'boolean',
        'review_session_size' => 'integer|min:3|max:20',
        'logo_url' => 'nullable|url:https|max:500',
        'brand_primary_color' => 'nullable|regex:/^#[0-9a-fA-F]{6}$/',
        'brand_secondary_color' => 'nullable|regex:/^#[0-9a-fA-F]{6}$/',
    ];

    public function index()
    {
        $out = [];
        $stored = Setting::values();
        foreach (Setting::DEFAULTS as $key => $default) {
            $out[$key] = array_key_exists($key, $stored) ? $stored[$key] : $default;
        }

        return response()->json($out);
    }

    public function update(Request $request)
    {
        $unknown = array_diff(array_keys($request->all()), array_keys(self::RULES));
        if ($unknown !== []) {
            $errors = [];
            foreach ($unknown as $key) {
                $errors[$key] = ['مفتاح غير معروف'];
            }

            return response()->json(['message' => 'مفتاح غير معروف', 'errors' => $errors], 422);
        }

        $isDefaultTenant = app(CurrentTenant::class)->idOrDefault() === Tenant::defaultId();
        if (! $isDefaultTenant) {
            $globalErrors = [];
            foreach (Setting::GLOBAL_KEYS as $key) {
                if ($request->exists($key)) {
                    $globalErrors[$key] = ['هذا الإعداد عام ويُدار من الجهة الرئيسية'];
                }
            }
            if ($globalErrors !== []) {
                return response()->json(['message' => 'هذا الإعداد عام ويُدار من الجهة الرئيسية', 'errors' => $globalErrors], 422);
            }
        }

        $data = $request->validate(self::RULES);

        // A newly saved logo re-derives the palette unless the request
        // explicitly carries manual colors; clearing the logo clears both.
        if (array_key_exists('logo_url', $data)) {
            if ($data['logo_url'] && empty($data['brand_primary_color'] ?? null)) {
                $palette = LogoPalette::fromUrl($data['logo_url']);
                if ($palette !== null) {
                    $data['brand_primary_color'] = $palette['primary'];
                    $data['brand_secondary_color'] = $palette['secondary'];
                }
            } elseif (! $data['logo_url']) {
                $data['brand_primary_color'] = null;
                $data['brand_secondary_color'] = null;
            }
        }

        foreach ($data as $key => $value) {
            Setting::put($key, $value);
        }

        return response()->json(['message' => 'تم حفظ الإعدادات']);
    }
}
