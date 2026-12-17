<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use App\Support\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    /** Per-account failure budget, independent of the per-IP route throttle. */
    private const LOGIN_MAX_ATTEMPTS = 10;

    private const LOGIN_DECAY_SECONDS = 900;

    public function register(RegisterRequest $request)
    {
        $data = $request->validated();

        $dxnId = trim((string) ($data['dxnId'] ?? ''));
        if ((bool) Setting::get('requires_member_id', true) && $dxnId === '') {
            return response()->json(['message' => 'رقم العضوية مطلوب', 'errors' => ['dxnId' => ['رقم العضوية مطلوب']]], 422);
        }

        if ($dxnId !== '') {
            $hash = User::hashDxnId($dxnId);
            if (User::withoutGlobalScopes()->where('dxn_id_hash', $hash)->exists()) {
                return response()->json(['message' => 'رقم العضوية مسجّل مسبقاً', 'errors' => ['dxnId' => ['رقم العضوية مسجّل مسبقاً']]], 422);
            }
        }

        $sponsorId = null;
        if (! empty($data['leaderDxnId'])) {
            // Leader lookup stays inside the current tenant (joinCode tenant or the default).
            $tenantId = app(CurrentTenant::class)->id() ?? Tenant::defaultId();
            $leader = User::where('tenant_id', $tenantId)
                ->where('dxn_id_hash', User::hashDxnId($data['leaderDxnId']))
                ->where('role', 'leader')
                ->first();
            if (! $leader) {
                return response()->json(['message' => 'لم يتم العثور على قائد بهذا الرقم', 'errors' => ['leaderDxnId' => ['لم يتم العثور على قائد بهذا الرقم']]], 422);
            }
            $sponsorId = $leader->id;
        }

        // role is server-owned: forceCreate bypasses the model's fillable list so the
        // in-memory model returned to UserResource matches the DB default (trainee).
        $user = User::forceCreate([
            'name' => $data['fullName'],
            'gender' => $data['gender'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'dxn_id' => $dxnId === '' ? null : $dxnId,
            'role' => 'trainee',
            'sponsor_id' => $sponsorId,
            'terms_accepted_at' => now(),
        ]);

        $tokenName = $request->header('X-Client') === 'android' ? 'mobile' : 'dashboard';

        return response()->json([
            'token' => $user->createToken($tokenName)->plainTextToken,
            'user' => new UserResource($user),
        ], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['login' => 'required|string', 'password' => 'required|string']);

        // Failures are counted per account, so rotating IPs does not bypass the limit.
        $throttleKey = 'login:'.sha1(mb_strtolower(trim($data['login'])));

        if (RateLimiter::tooManyAttempts($throttleKey, self::LOGIN_MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'message' => 'Too many login attempts. Try again later.',
            ], 429)->header('Retry-After', (string) $seconds);
        }

        $user = User::where('email', $data['login'])->orWhere('phone', $data['login'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($throttleKey, self::LOGIN_DECAY_SECONDS);

            return response()->json(['message' => 'Invalid credentials'], 401);
        }
        if (! $user->is_active) {
            return response()->json(['message' => 'Account is inactive'], 403);
        }
        if ($user->role === 'super_admin' && $request->header('X-Client') === 'android') {
            return response()->json(['message' => 'حساب إدارة المنصة يعمل من لوحة الإدارة فقط'], 403);
        }
        if ($user->tenant_id !== null) {
            $tenant = Tenant::find($user->tenant_id);
            if ($tenant !== null && ! $tenant->isActive()) {
                return response()->json(['message' => 'تم إيقاف هذه الجهة'], 403);
            }
        }

        RateLimiter::clear($throttleKey);

        $tokenName = $request->header('X-Client') === 'android' ? 'mobile' : 'dashboard';
        $token = $tokenName === 'dashboard'
            ? $user->createToken('dashboard', ['*'], now()->addMinutes((int) Setting::get('session_minutes', Setting::DEFAULTS['session_minutes'], $user->tenant_id)))
            : $user->createToken('mobile');

        return response()->json([
            'token' => $token->plainTextToken,
            'user' => new UserResource($user),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    public function me(Request $request)
    {
        // /me skips the tenant middleware, so check suspension here too.
        $tenantId = $request->user()->tenant_id;
        if ($tenantId !== null && ! Tenant::find($tenantId)?->isActive()) {
            return response()->json(['message' => 'تم إيقاف هذه الجهة'], 403);
        }

        return new UserResource($request->user());
    }
}
