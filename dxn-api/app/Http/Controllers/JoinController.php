<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\Tenant;

class JoinController extends Controller
{
    /** Leader invite link of the default tenant (/join/{dxnId}). */
    public function show(string $dxnId)
    {
        if (! preg_match('/^[A-Za-z0-9-]{1,32}$/', $dxnId)) {
            abort(404);
        }

        return $this->render(Tenant::defaultId(), $dxnId);
    }

    /** Tenant invite link (/t/{code}). */
    public function tenant(string $code)
    {
        $tenant = Tenant::findActiveByCode($code);
        if ($tenant === null) {
            abort(404);
        }

        return $this->render((int) $tenant->id, null, $tenant->code);
    }

    private function render(int $tenantId, ?string $dxnId, ?string $teamCode = null)
    {
        $value = fn (string $key): mixed => Setting::get($key, Setting::DEFAULTS[$key] ?? null, $tenantId);

        $downloadUrl = $value('app_download_url');
        if (! $downloadUrl) {
            $latest = AppConfigController::latestApk();
            if ($latest) {
                $downloadUrl = asset('downloads/'.$latest['file']);
            }
        }

        return view('join', [
            'dxnId' => $dxnId,
            'teamCode' => $teamCode,
            'teamName' => (string) $value('team_name'),
            'teamTagline' => (string) ($value('team_tagline') ?? ''),
            'downloadUrl' => $downloadUrl ? (string) $downloadUrl : null,
            'logoUrl' => $value('logo_url') ? (string) $value('logo_url') : null,
            'brandPrimary' => self::hexColor($value('brand_primary_color')),
            'brandSecondary' => self::hexColor($value('brand_secondary_color')),
        ]);
    }

    /** Only #rrggbb values may reach the inline CSS custom properties. */
    private static function hexColor(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? $value : null;
    }
}
