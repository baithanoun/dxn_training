<?php

namespace App\Http\Controllers\Super;

use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Models\ReviewItem;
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
        // Moving a user between tenants (e.g. someone who joined the default tenant by mistake).
        if ($request->has('tenantId')) {
            $data = $request->validate(['tenantId' => 'required|exists:tenants,id']);
            $user = User::where('role', '!=', 'super_admin')->findOrFail($id);
            if ((string) $user->tenant_id !== (string) $data['tenantId']) {
                $user->forceFill(['tenant_id' => $data['tenantId'], 'sponsor_id' => null])->save();
                // Members led by this user stay in the old tenant, so their link is cut too.
                User::where('sponsor_id', $user->id)->update(['sponsor_id' => null]);
                $user->tokens()->delete();
                // Their review questions belong to the old tenant's content.
                ReviewItem::where('user_id', $user->id)->delete();
            }
            $request->request->remove('tenantId');
            if ($request->except('tenantId') === []) {
                return $this->show($id, app(ProgressService::class));
            }
        }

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
