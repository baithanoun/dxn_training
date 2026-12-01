<?php

namespace App\Http\Controllers;

use App\Models\Setting;

class JoinController extends Controller
{
    public function show(string $dxnId)
    {
        if (! preg_match('/^[A-Za-z0-9-]{1,32}$/', $dxnId)) {
            abort(404);
        }

        $value = fn (string $key): mixed => Setting::get($key, Setting::DEFAULTS[$key] ?? null);

        $downloadUrl = $value('app_download_url');
        if (! $downloadUrl) {
            $latest = AppConfigController::latestApk();
            if ($latest) {
                $downloadUrl = asset('downloads/'.$latest['file']);
            }
        }

        return view('join', [
            'dxnId' => $dxnId,
            'teamName' => (string) $value('team_name'),
            'teamTagline' => (string) $value('team_tagline'),
            'downloadUrl' => $downloadUrl ? (string) $downloadUrl : null,
        ]);
    }
}
