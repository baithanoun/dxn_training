<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $u = new User;
        $u->forceFill(['name' => 'Super', 'email' => 'super@x.test', 'password' => 'secret123', 'role' => 'super_admin', 'tenant_id' => null, 'is_active' => true])->save();

        return $u;
    }

    public function test_platform_admin_lists_users_of_all_tenants_and_edits_one(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'tajweed']);
        $a = User::factory()->create(['role' => 'trainee', 'name' => 'من الافتراضية']);
        $b = User::factory()->create(['role' => 'trainee', 'name' => 'من التجويد', 'tenant_id' => $tenant->id]);
        $super = $this->superAdmin();

        $this->actingAs($super, 'sanctum')->getJson('/api/super/users')
            ->assertOk()->assertJsonFragment(['fullName' => 'من الافتراضية'])->assertJsonFragment(['fullName' => 'من التجويد'])
            ->assertJsonMissing(['fullName' => 'Super']);
        $this->actingAs($super, 'sanctum')->getJson("/api/super/users?tenantId={$tenant->id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.tenantName', $tenant->name);

        $this->actingAs($super, 'sanctum')->getJson("/api/super/users/{$b->id}")->assertOk()->assertJsonStructure(['sectionsProgress']);
        $this->actingAs($super, 'sanctum')->putJson("/api/super/users/{$b->id}", ['fullName' => 'اسم جديد', 'password' => 'new-password-1'])
            ->assertOk()->assertJsonPath('fullName', 'اسم جديد');
        $this->assertTrue(Hash::check('new-password-1', $b->fresh()->password));
        $this->assertSame('من الافتراضية', $a->fresh()->name);
    }

    public function test_tenant_admin_cannot_use_platform_endpoints(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin, 'sanctum')->getJson('/api/super/users')->assertForbidden();
    }

    public function test_leader_edits_only_own_members(): void
    {
        $leader = User::factory()->create(['role' => 'leader']);
        $mine = User::factory()->create(['role' => 'trainee', 'sponsor_id' => $leader->id, 'email' => 'm@x.test']);
        $other = User::factory()->create(['role' => 'trainee']);

        $this->actingAs($leader, 'sanctum')->putJson("/api/leader/members/{$mine->id}", ['fullName' => 'عضو معدّل', 'phone' => '0599000000'])
            ->assertOk()->assertJsonPath('data.fullName', 'عضو معدّل');
        $this->actingAs($leader, 'sanctum')->postJson("/api/leader/members/{$mine->id}/password", ['password' => 'member-pass-1'])->assertNoContent();
        $fresh = $mine->fresh();
        $this->assertTrue(Hash::check('member-pass-1', $fresh->password));
        $this->assertTrue((bool) $fresh->must_change_password);

        $this->actingAs($leader, 'sanctum')->putJson("/api/leader/members/{$other->id}", ['fullName' => 'x'])->assertNotFound();
        $this->actingAs($mine, 'sanctum')->putJson("/api/leader/members/{$other->id}", ['fullName' => 'x'])->assertForbidden();
        $this->actingAs($leader, 'sanctum')->putJson("/api/leader/members/{$mine->id}", ['email' => null, 'phone' => null])->assertStatus(422);
    }

    public function test_platform_admin_moves_user_to_another_tenant(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'tajweed']);
        $leader = User::factory()->create(['role' => 'leader']);
        $user = User::factory()->create(['role' => 'trainee', 'sponsor_id' => $leader->id]);
        $tenantAdmin = User::factory()->create(['role' => 'admin', 'tenant_id' => $tenant->id]);

        $this->actingAs($this->superAdmin(), 'sanctum')->putJson("/api/super/users/{$user->id}", ['tenantId' => $tenant->id])->assertOk();
        $fresh = $user->fresh();
        $this->assertSame($tenant->id, $fresh->tenant_id);
        $this->assertNull($fresh->sponsor_id);

        $this->app['auth']->forgetGuards();
        $this->actingAs($tenantAdmin, 'sanctum')->getJson('/api/admin/users')->assertOk()->assertJsonFragment(['id' => (string) $user->id]);
    }
}
