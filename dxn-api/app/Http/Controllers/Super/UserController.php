<?php

namespace App\Http\Controllers\Super;

use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Models\User;
use App\Services\ProgressService;
use App\Support\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Platform admin view of users across all tenants. Reuses the tenant admin's logic; for a
 * single user it runs inside that user's tenant so progress and leader rules see the right data.
 */
class UserController extends AdminUserController
{
    public function index(Request $request): JsonResponse
    {
        $query = $this->listQuery($request)->with('tenant')->where('role', '!=', 'super_admin');
        if ($tenantId = $request->input('tenantId')) {
            $query->where('tenant_id', $tenantId);
        }

        return $this->paginated($query, $request);
    }

    public function show(string $id, ProgressService $progress)
    {
        $this->enterTenantOf($id);

        return parent::show($id, $progress);
    }

    public function update(Request $request, string $id)
    {
        $this->enterTenantOf($id);

        return parent::update($request, $id);
    }

    public function resetPassword(string $id)
    {
        $this->enterTenantOf($id);

        return parent::resetPassword($id);
    }

    private function enterTenantOf(string $id): void
    {
        $user = User::where('role', '!=', 'super_admin')->findOrFail($id);
        app(CurrentTenant::class)->set($user->tenant_id);
    }
}
