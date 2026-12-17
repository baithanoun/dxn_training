<?php

namespace Tests\Feature\Super;

use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class TenantsTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->create(['role' => 'super_admin']);
    }

    private function tenantAdmin(Tenant $tenant): User
    {
        return User::factory()->create(['role' => 'admin', 'tenant_id' => $tenant->id, 'password' => 'secret123']);
    }

    public function test_only_super_admin_can_manage_tenants(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $trainee = User::factory()->create(['role' => 'trainee']);

        $this->getJson('/api/super/tenants')->assertStatus(401);
        $this->actingAs($admin, 'sanctum')->getJson('/api/super/tenants')->assertStatus(403);
        $this->actingAs($trainee, 'sanctum')->getJson('/api/super/tenants')->assertStatus(403);
        $this->actingAs($admin, 'sanctum')->postJson('/api/super/tenants', ['name' => 'x'])->assertStatus(403);
    }

    public function test_super_admin_cannot_use_admin_routes(): void
    {
        $this->actingAs($this->superAdmin(), 'sanctum')
            ->getJson('/api/admin/content/tree')
            ->assertStatus(403);
    }

    public function test_create_tenant_seeds_branding_and_normalizes_code(): void
    {
        $response = $this->actingAs($this->superAdmin(), 'sanctum')
            ->postJson('/api/super/tenants', ['name' => 'دار التجويد', 'code' => 'Tajweed'])
            ->assertCreated()
            ->assertJsonPath('code', 'tajweed')
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('isDefault', false);

        $id = (int) $response->json('id');
        $this->assertSame('دار التجويد', Setting::get('team_name', null, $id));
        $this->assertSame('', Setting::get('team_tagline', null, $id));
        $this->assertFalse(Setting::get('requires_member_id', true, $id));
    }

    public function test_create_tenant_with_logo_url_saves_branding(): void
    {
        $response = $this->actingAs($this->superAdmin(), 'sanctum')
            ->postJson('/api/super/tenants', [
                'name' => 'دار التجويد',
                'code' => 'tajweed',
                'logo_url' => 'https://example.org/tajweed-logo.png',
            ])->assertCreated()
            ->assertJsonPath('logoUrl', 'https://example.org/tajweed-logo.png');

        $id = (int) $response->json('id');
        $this->assertSame('https://example.org/tajweed-logo.png', Setting::get('logo_url', null, $id));
        // example.org serves HTML, not an image: derivation must degrade to null, not fail.
        $this->assertNull($response->json('brandPrimaryColor'));
    }

    public function test_create_tenant_with_manager_creates_both_atomically(): void
    {
        $response = $this->actingAs($this->superAdmin(), 'sanctum')
            ->postJson('/api/super/tenants', [
                'name' => 'دار التجويد',
                'code' => 'tajweed',
                'fullName' => 'مدير التجويد',
                'email' => 'manager@tajweed.local',
                'password' => 'secret123',
            ])->assertCreated()
            ->assertJsonPath('code', 'tajweed');

        $tenantId = (int) $response->json('id');
        $manager = User::withoutGlobalScopes()->where('email', 'manager@tajweed.local')->first();
        $this->assertNotNull($manager);
        $this->assertSame('admin', $manager->role);
        $this->assertSame($tenantId, $manager->tenant_id);

        $this->postJson('/api/auth/login', ['login' => 'manager@tajweed.local', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('user.tenantCode', 'tajweed');
    }

    public function test_create_tenant_with_partial_manager_data_rejected_and_nothing_created(): void
    {
        $this->actingAs($this->superAdmin(), 'sanctum')
            ->postJson('/api/super/tenants', [
                'name' => 'جهة ناقصة',
                'code' => 'partial-tenant',
                'fullName' => 'مدير ناقص',
            ])->assertStatus(422)
            ->assertJsonValidationErrors(['password', 'email']);

        $this->assertSame(0, Tenant::where('code', 'partial-tenant')->count());
    }

    public function test_update_tenant_edits_name_code_logo_and_manual_palette(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'oldcode']);

        $this->actingAs($this->superAdmin(), 'sanctum')
            ->patchJson("/api/super/tenants/{$tenant->id}", [
                'name' => 'اسم جديد',
                'code' => 'NEWCODE',
                'logo_url' => 'https://example.org/new-logo.png',
                'brand_primary_color' => '#123456',
                'brand_secondary_color' => '#abcdef',
            ])->assertOk()
            ->assertJsonPath('name', 'اسم جديد')
            ->assertJsonPath('code', 'newcode')
            ->assertJsonPath('logoUrl', 'https://example.org/new-logo.png')
            ->assertJsonPath('brandPrimaryColor', '#123456')
            ->assertJsonPath('brandSecondaryColor', '#abcdef');

        $this->assertSame('#123456', Setting::get('brand_primary_color', null, $tenant->id));
        $this->assertSame('#abcdef', Setting::get('brand_secondary_color', null, $tenant->id));
    }

    public function test_update_tenant_duplicate_code_rejected(): void
    {
        $first = Tenant::factory()->create(['code' => 'first-code']);
        $second = Tenant::factory()->create(['code' => 'second-code']);

        $this->actingAs($this->superAdmin(), 'sanctum')
            ->patchJson("/api/super/tenants/{$second->id}", ['code' => $first->code])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_super_admin_can_reset_tenant_manager_password_via_update(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'reset-tenant']);
        $manager = $this->tenantAdmin($tenant);

        $this->actingAs($this->superAdmin(), 'sanctum')
            ->patchJson("/api/super/tenants/{$tenant->id}", [
                'manager_id' => $manager->id,
                'manager_password' => 'newsecret456',
            ])->assertOk();

        $this->assertTrue(Hash::check('newsecret456', $manager->fresh()->password));

        $this->postJson('/api/auth/login', ['login' => $manager->email, 'password' => 'newsecret456'])
            ->assertOk()
            ->assertJsonPath('user.tenantCode', 'reset-tenant');
    }

    public function test_reset_rejects_manager_from_another_tenant_without_applying_edit(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'first-tenant', 'name' => 'الأولى']);
        $other = Tenant::factory()->create(['code' => 'second-tenant']);
        $foreignManager = $this->tenantAdmin($other);

        $this->actingAs($this->superAdmin(), 'sanctum')
            ->patchJson("/api/super/tenants/{$tenant->id}", [
                'name' => 'اسم يجب ألا يُحفظ',
                'manager_id' => $foreignManager->id,
                'manager_password' => 'newsecret456',
            ])->assertStatus(422)
            ->assertJsonValidationErrors('manager_id');

        $this->assertSame('الأولى', $tenant->fresh()->name);
    }

    public function test_list_tenant_admins_returns_only_that_tenants_admins(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'listed-tenant']);
        $own = $this->tenantAdmin($tenant);
        $otherTenant = Tenant::factory()->create(['code' => 'other-tenant']);
        $this->tenantAdmin($otherTenant);

        $this->actingAs($this->superAdmin(), 'sanctum')
            ->getJson("/api/super/tenants/{$tenant->id}/admins")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', (string) $own->id);

        $this->actingAs($this->tenantAdmin($tenant), 'sanctum')
            ->getJson("/api/super/tenants/{$tenant->id}/admins")
            ->assertStatus(403);
    }

    public function test_super_admin_can_upload_tenant_logo_media(): void
    {
        Storage::fake('public');

        $this->actingAs($this->superAdmin(), 'sanctum')
            ->post('/api/super/media', [
                'file' => UploadedFile::fake()->image('logo.png', 120, 120),
            ])->assertCreated()
            ->assertJsonPath('type', 'image');
    }

    public function test_duplicate_code_rejected(): void
    {
        $this->actingAs($this->superAdmin(), 'sanctum')
            ->postJson('/api/super/tenants', ['name' => 'أخرى', 'code' => 'DXN'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_create_tenant_admin_can_log_in_and_sees_only_own_tenant(): void
    {
        $response = $this->actingAs($this->superAdmin(), 'sanctum')
            ->postJson('/api/super/tenants', ['name' => 'دار التجويد', 'code' => 'tajweed'])
            ->assertCreated();
        $tenantId = (int) $response->json('id');

        $this->actingAs($this->superAdmin(), 'sanctum')
            ->postJson("/api/super/tenants/{$tenantId}/admins", [
                'fullName' => 'مدير التجويد',
                'email' => 'admin@tajweed.local',
                'password' => 'secret123',
            ])->assertCreated()
            ->assertJsonPath('role', 'ADMIN');

        $token = $this->postJson('/api/auth/login', ['login' => 'admin@tajweed.local', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('user.tenantCode', 'tajweed')
            ->json('token');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/admin/content/tree')
            ->assertOk()
            ->assertJsonPath('0.title', null);
    }

    public function test_cannot_suspend_default_tenant(): void
    {
        $default = Tenant::where('is_default', true)->sole();

        $this->actingAs($this->superAdmin(), 'sanctum')
            ->patchJson("/api/super/tenants/{$default->id}", ['status' => 'suspended'])
            ->assertStatus(422);
    }

    public function test_suspending_tenant_revokes_tokens_and_blocks_login(): void
    {
        $super = $this->superAdmin();
        $tenant = $this->actingAs($super, 'sanctum')
            ->postJson('/api/super/tenants', ['name' => 'دار التجويد', 'code' => 'tajweed'])
            ->assertCreated()->json();
        $admin = $this->tenantAdmin(Tenant::find($tenant['id']));
        $token = $admin->createToken('dashboard')->plainTextToken;

        $this->actingAs($super, 'sanctum')
            ->patchJson("/api/super/tenants/{$tenant['id']}", ['status' => 'suspended'])
            ->assertOk()
            ->assertJsonPath('status', 'suspended');

        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $admin->id)->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/admin/content/tree')->assertStatus(401);

        $this->postJson('/api/auth/login', ['login' => $admin->email, 'password' => 'secret123'])
            ->assertStatus(403);
    }

    public function test_me_is_forbidden_for_suspended_tenant_user(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'paused', 'status' => 'suspended']);
        $admin = $this->tenantAdmin($tenant);

        $this->actingAs($admin, 'sanctum')->getJson('/api/auth/me')->assertStatus(403);
    }
}
