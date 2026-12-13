<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            if ($user->tenant_id === null) {
                return response()->json(['message' => 'هذا الحساب لا ينتمي لأي جهة'], 403);
            }
            $tenant = Tenant::find($user->tenant_id);
            if ($tenant === null || ! $tenant->isActive()) {
                return response()->json(['message' => 'تم إيقاف هذه الجهة'], 403);
            }
            app(CurrentTenant::class)->set((int) $user->tenant_id);
        } else {
            $code = $request->query('team') ?? $request->input('joinCode');
            $tenant = Tenant::findActiveByCode(is_string($code) ? $code : null);
            if ($tenant !== null) {
                app(CurrentTenant::class)->set($tenant->id);
            }
        }

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        app(CurrentTenant::class)->set(null);
    }
}
