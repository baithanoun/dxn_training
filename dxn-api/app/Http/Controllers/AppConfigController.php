<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\Tenant;
use App\Support\CurrentTenant;
use Illuminate\Http\Request;

class AppConfigController extends Controller
{
    /** Written by scripts/release-android.ps1 next to the published APK. */
    public const LATEST_APK_MANIFEST = 'downloads/latest.json';

    public function index(Request $request)
    {
        $code = $request->query('team');
        $tenant = null;
        if (is_string($code) && trim($code) !== '') {
            $tenant = Tenant::findActiveByCode($code);
            if ($tenant === null) {
                return response()->json(['message' => 'كود الجهة غير صحيح'], 404);
            }
        }
        $displayTenant = $tenant ?? Tenant::find(app(CurrentTenant::class)->idOrDefault());

        $value = function (string $key): mixed {
            return Setting::get($key, Setting::DEFAULTS[$key]);
        };

        $latest = self::latestApk();

        return response()->json([
            'appName' => $value('app_name'),
            'teamName' => $value('team_name'),
            'teamTagline' => $value('team_tagline'),
            'teamBio' => $value('team_bio'),
            'teamWelcome' => $value('team_welcome'),
            'maintenanceMode' => $value('maintenance_mode'),
            // A link set in the dashboard (e.g. Google Play) wins over the bundled APK.
            'appDownloadUrl' => $value('app_download_url')
                ?: ($latest ? asset('downloads/'.$latest['file']) : null),
            'appVersion' => $latest['versionName'] ?? $value('app_version'),
            'appVersionCode' => $latest['versionCode'] ?? null,
            'teamCode' => $displayTenant?->code,
            'requiresMemberId' => (bool) $value('requires_member_id'),
            'logoUrl' => $value('logo_url'),
            'brandPrimaryColor' => $value('brand_primary_color'),
            'brandSecondaryColor' => $value('brand_secondary_color'),
        ]);
    }

    /** @return array{versionCode:int, versionName:string, file:string}|null */
    public static function latestApk(): ?array
    {
        $path = public_path(self::LATEST_APK_MANIFEST);
        if (! is_file($path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($path), true);
        $valid = is_array($data)
            && is_int($data['versionCode'] ?? null)
            && is_string($data['versionName'] ?? null)
            && is_string($data['file'] ?? null)
            && preg_match('/^[A-Za-z0-9._-]+\.apk$/', $data['file'])
            && is_file(public_path('downloads/'.$data['file']));

        return $valid ? $data : null;
    }
}
