<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminUserResource;
use App\Models\User;
use App\Services\ProgressService;
use App\Support\CurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        return $this->paginated($this->listQuery($request), $request);
    }

    /** Filters shared with the platform-admin users list. */
    protected function listQuery(Request $request): Builder
    {
        $query = User::query()->with('sponsor');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
                $hash = User::hashDxnId($search);
                $q->orWhere('dxn_id_hash', $hash);
            });
        }

        if ($role = $request->input('role')) {
            $query->where('role', strtolower($role));
        }

        if ($gender = $request->input('gender')) {
            $query->where('gender', strtolower($gender));
        }

        if ($status = $request->input('status')) {
            if ($status === 'active') {
                $query->where('last_activity_date', '>=', now()->subDays(3)->toDateString());
            } elseif ($status === 'inactive') {
                $query->where(function ($q) {
                    $q->whereNull('last_activity_date')
                        ->orWhere('last_activity_date', '<', now()->subDays(3)->toDateString());
                })->where('is_active', true);
            } elseif ($status === 'disabled') {
                $query->where('is_active', false);
            }
        }

        if ($leaderId = $request->input('leaderId')) {
            $query->where('sponsor_id', $leaderId);
        }

        return $query;
    }

    protected function paginated(Builder $query, Request $request): JsonResponse
    {
        $perPage = min((int) $request->input('perPage', 20), 100);
        $page = (int) $request->input('page', 1);

        $paginator = $query->orderBy('id', 'desc')->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data' => AdminUserResource::collection($paginator->items()),
            'meta' => [
                'page' => $paginator->currentPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
                'lastPage' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(string $id, ProgressService $progress)
    {
        $user = User::with('sponsor', 'certificates.section')->findOrFail($id);

        $resource = new AdminUserResource($user);
        $data = $resource->resolve();
        $data['certificates'] = $user->certificates->map(fn ($c) => [
            'sectionId' => (string) $c->section_id,
            'sectionTitle' => $c->section?->title,
            'code' => $c->code,
            'issuedAt' => $c->issued_at?->toDateString(),
        ])->values();
        $data['sectionsProgress'] = $progress->sectionProgress($user);

        return response()->json($data);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'fullName' => 'required|string|max:255',
            'email' => 'nullable|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:32|unique:users,phone',
            'password' => 'required|string|min:8',
            'dxnId' => 'nullable|string|max:64',
            'role' => 'required|in:admin,leader,trainee',
            'leaderId' => ['nullable', Rule::exists('users', 'id')->where('tenant_id', app(CurrentTenant::class)->id())],
            'gender' => 'nullable|in:male,female',
        ]);

        if (empty($data['email']) && empty($data['phone'])) {
            return response()->json(['message' => 'أدخل البريد الإلكتروني أو رقم الهاتف', 'errors' => ['email' => ['أدخل البريد الإلكتروني أو رقم الهاتف']]], 422);
        }

        if (! empty($data['leaderId'])) {
            $leader = User::find($data['leaderId']);
            if (! $leader || $leader->role !== 'leader') {
                return response()->json(['message' => 'المستخدم المختار ليس قائداً', 'errors' => ['leaderId' => ['اختر مستخدماً دوره قائد']]], 422);
            }
        }

        // role is validated server-side; forceCreate is needed because User's fillable list excludes it.
        $user = User::forceCreate([
            'name' => $data['fullName'],
            'gender' => $data['gender'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'dxn_id' => $data['dxnId'] ?? null,
            'role' => $data['role'],
            'sponsor_id' => $data['leaderId'] ?? null,
        ]);

        return response()->json(new AdminUserResource($user->load('sponsor')), 201);
    }

    /** Issue a temporary password for a leader/trainee who forgot theirs; shown once to the admin. */
    public function resetPassword(string $id)
    {
        $user = User::findOrFail($id);
        if (! in_array($user->role, ['leader', 'trainee'], true)) {
            return response()->json(['message' => 'يمكن إعادة تعيين كلمة مرور القادة والمتدربين فقط'], 422);
        }

        // Unambiguous characters so it can be read out or typed from a message.
        $temporary = collect(range(1, 8))->map(fn () => '23456789abcdefghjkmnpqrstuvwxyz'[random_int(0, 30)])->implode('');
        $user->forceFill(['password' => $temporary, 'must_change_password' => true])->save();
        $user->tokens()->delete();

        return response()->json(['temporaryPassword' => $temporary]);
    }

    public function update(Request $request, string $id)
    {
        $user = User::findOrFail($id);
        $current = $request->user();

        $data = $request->validate([
            'fullName' => 'sometimes|string|max:255',
            'email' => 'sometimes|nullable|email|max:255|unique:users,email,'.$id,
            'phone' => 'sometimes|nullable|string|max:32|unique:users,phone,'.$id,
            'password' => 'sometimes|string|min:8',
            'dxnId' => 'sometimes|nullable|string|max:64',
            'role' => 'sometimes|in:admin,leader,trainee',
            'leaderId' => ['sometimes', 'nullable', Rule::exists('users', 'id')->where('tenant_id', app(CurrentTenant::class)->id())],
            'isActive' => 'sometimes|boolean',
            'gender' => 'sometimes|nullable|in:male,female',
        ]);

        if (isset($data['role']) && (string) $current->id === $id && $data['role'] !== $user->role) {
            return response()->json(['message' => 'لا يمكنك تغيير دورك', 'errors' => ['role' => ['لا يمكنك تغيير دورك']]], 422);
        }
        if (isset($data['isActive']) && ! $data['isActive'] && (string) $current->id === $id) {
            return response()->json(['message' => 'لا يمكنك إيقاف حسابك', 'errors' => ['isActive' => ['لا يمكنك إيقاف حسابك']]], 422);
        }

        // Never leave the system without an active administrator.
        $losesAdmin = $user->role === 'admin' && (bool) $user->is_active
            && ((array_key_exists('role', $data) && $data['role'] !== 'admin')
                || (array_key_exists('isActive', $data) && ! $data['isActive']));
        if ($losesAdmin && ! User::where('role', 'admin')->where('is_active', true)->whereKeyNot($user->id)->exists()) {
            $field = array_key_exists('isActive', $data) && ! $data['isActive'] ? 'isActive' : 'role';

            return response()->json([
                'message' => 'لا يمكن إزالة آخر مدير نشط',
                'errors' => [$field => ['يجب أن يبقى مدير نشط واحد على الأقل']],
            ], 422);
        }

        if (isset($data['leaderId']) && $data['leaderId']) {
            $leader = User::find($data['leaderId']);
            if (! $leader || $leader->role !== 'leader') {
                return response()->json(['message' => 'المستخدم المختار ليس قائداً', 'errors' => ['leaderId' => ['اختر مستخدماً دوره قائد']]], 422);
            }
        }

        $passwordChanged = array_key_exists('password', $data);

        if (array_key_exists('fullName', $data)) {
            $user->name = $data['fullName'];
        }
        if (array_key_exists('gender', $data)) {
            $user->gender = $data['gender'];
        }
        if (array_key_exists('email', $data)) {
            $user->email = $data['email'];
        }
        if (array_key_exists('phone', $data)) {
            $user->phone = $data['phone'];
        }
        if (array_key_exists('password', $data)) {
            $user->password = $data['password'];
        }
        if (array_key_exists('dxnId', $data)) {
            $user->dxn_id = $data['dxnId'];
        }
        if (array_key_exists('role', $data)) {
            $user->role = $data['role'];
        }
        if (array_key_exists('leaderId', $data)) {
            $user->sponsor_id = $data['leaderId'];
        }
        if (array_key_exists('isActive', $data)) {
            $user->is_active = $data['isActive'];
            if (! $data['isActive']) {
                $user->tokens()->delete();
            }
        }
        $user->save();

        if ($passwordChanged) {
            $currentToken = $current->currentAccessToken();
            if ((string) $current->id === $id && $currentToken && method_exists($currentToken, 'getKey')) {
                $user->tokens()->whereKeyNot($currentToken->getKey())->delete();
            } else {
                $user->tokens()->delete();
            }
        }

        return response()->json(new AdminUserResource($user->load('sponsor')));
    }

    public function export(Request $request)
    {
        $query = User::query()->with('sponsor');
        // apply same filters as index
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
                $hash = User::hashDxnId($search);
                $q->orWhere('dxn_id_hash', $hash);
            });
        }
        if ($role = $request->input('role')) {
            $query->where('role', strtolower($role));
        }

        $users = $query->orderBy('id', 'desc')->get();

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF"); // BOM
        fputcsv($handle, ['الاسم', 'البريد', 'الهاتف', 'رقم العضوية', 'الدور', 'القائد', 'XP', 'آخر نشاط', 'الحالة']);
        foreach ($users as $u) {
            $lastActivity = $u->last_activity_date?->toDateString();
            if (! $u->is_active) {
                $status = 'DISABLED';
            } elseif ($lastActivity !== null && $lastActivity >= now()->subDays(3)->toDateString()) {
                $status = 'ACTIVE';
            } else {
                $status = 'INACTIVE';
            }

            fputcsv($handle, [
                $this->csvSafe($u->name),
                $this->csvSafe((string) $u->email),
                $this->csvSafe((string) $u->phone),
                $this->csvSafe((string) $u->dxn_id),
                $this->csvSafe($u->role),
                $this->csvSafe($u->sponsor?->name),
                $this->csvSafe((string) $u->total_xp),
                $this->csvSafe($lastActivity),
                $this->csvSafe($status),
            ]);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="users.csv"',
        ]);
    }

    /** Neutralize spreadsheet formula injection before fputcsv quotes the cell. */
    private function csvSafe(?string $v): string
    {
        $value = $v ?? '';

        return $value !== '' && str_contains('=+-@', $value[0]) ? "'".$value : $value;
    }
}
