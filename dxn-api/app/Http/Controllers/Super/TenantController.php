<?php

namespace App\Http\Controllers\Super;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminUserResource;
use App\Http\Resources\Super\TenantResource;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use App\Support\LogoPalette;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class TenantController extends Controller
{
    public function index(): JsonResponse
    {
        $tenants = Tenant::orderBy('name')->get();

        return response()->json(TenantResource::collection($tenants)->resolve());
    }

    public function store(Request $request): JsonResponse
    {
        if ($request->filled('code')) {
            $request->merge(['code' => strtolower(trim((string) $request->input('code')))]);
        }

        $data = $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'nullable|string|regex:/^[A-Za-z0-9-]{3,32}$/|unique:tenants,code',
            // Plain url (not url:https): same-origin uploads are http in dev.
            'logo_url' => 'nullable|url|max:500',
        ]);

        $code = $data['code'] ?? $this->generateCode();

        $tenant = DB::transaction(function () use ($data, $code) {
            $tenant = Tenant::create([
                'name' => $data['name'],
                'code' => $code,
                'status' => 'active',
                'is_default' => false,
            ]);

            // Seed neutral branding so a new tenant never shows DXN texts.
            Setting::put('app_name', $data['name'], $tenant->id);
            Setting::put('team_name', $data['name'], $tenant->id);
            Setting::put('team_tagline', '', $tenant->id);
            Setting::put('team_bio', '', $tenant->id);
            Setting::put('team_welcome', '', $tenant->id);
            Setting::put('requires_member_id', false, $tenant->id);

            if (! empty($data['logo_url'])) {
                Setting::put('logo_url', $data['logo_url'], $tenant->id);
                $this->derivePalette($data['logo_url'], $tenant->id);
            }

            return $tenant;
        });

        return (new TenantResource($tenant))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $tenant = Tenant::findOrFail($id);

        $data = $request->validate([
            'name' => 'sometimes|string|max:100',
            'status' => 'sometimes|in:active,suspended',
            'logo_url' => 'nullable|url|max:500',
        ]);

        if (($data['status'] ?? null) === 'suspended' && $tenant->is_default) {
            return response()->json([
                'message' => 'لا يمكن إيقاف الجهة الافتراضية',
                'errors' => ['status' => ['لا يمكن إيقاف الجهة الافتراضية']],
            ], 422);
        }

        $logoProvided = array_key_exists('logo_url', $data);
        $logoUrl = $data['logo_url'] ?? null;
        unset($data['logo_url']);
        $tenant->update($data);

        if ($logoProvided) {
            Setting::put('logo_url', $logoUrl, $tenant->id);
            if ($logoUrl) {
                $this->derivePalette($logoUrl, $tenant->id);
            } else {
                Setting::put('brand_primary_color', null, $tenant->id);
                Setting::put('brand_secondary_color', null, $tenant->id);
            }
        }

        if (($data['status'] ?? null) === 'suspended') {
            $userIds = User::withoutGlobalScopes()->where('tenant_id', $tenant->id)->pluck('id');
            PersonalAccessToken::where('tokenable_type', User::class)
                ->whereIn('tokenable_id', $userIds)
                ->delete();
        }

        return response()->json(new TenantResource($tenant));
    }

    public function storeAdmin(Request $request, string $id): JsonResponse
    {
        $tenant = Tenant::findOrFail($id);

        $data = $request->validate([
            'fullName' => 'required|string|max:255',
            'email' => 'nullable|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:32|unique:users,phone',
            'password' => 'required|string|min:8',
        ]);

        if (empty($data['email']) && empty($data['phone'])) {
            return response()->json([
                'message' => 'Email or phone required',
                'errors' => ['email' => ['Email or phone is required']],
            ], 422);
        }

        $user = User::forceCreate([
            'name' => $data['fullName'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'role' => 'admin',
            'tenant_id' => $tenant->id,
            'is_active' => true,
        ]);

        return response()->json(new AdminUserResource($user->load('sponsor')), 201);
    }

    /** Stores the palette derived from the logo; failure keeps nulls (views fall back to defaults). */
    private function derivePalette(string $logoUrl, int $tenantId): void
    {
        $palette = LogoPalette::fromUrl($logoUrl);
        if ($palette !== null) {
            Setting::put('brand_primary_color', $palette['primary'], $tenantId);
            Setting::put('brand_secondary_color', $palette['secondary'], $tenantId);
        }
    }

    private function generateCode(): string
    {
        do {
            $code = Str::lower(Str::random(8));
        } while (Tenant::where('code', $code)->exists());

        return $code;
    }
}
