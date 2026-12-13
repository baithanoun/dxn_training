<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\Tenant;
use App\Models\User;
use App\Support\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_scope_filters_by_current_tenant_and_fills_on_create(): void
    {
        $other = Tenant::factory()->create();
        app(CurrentTenant::class)->set($other->id);
        $s = Section::create(['title' => 'X', 'order_index' => 1]);
        $this->assertSame($other->id, $s->tenant_id);
        app(CurrentTenant::class)->set(Tenant::defaultId());
        $this->assertNull(Section::find($s->id));
    }

    public function test_create_without_current_tenant_uses_default(): void
    {
        app(CurrentTenant::class)->set(null);
        $this->assertSame(Tenant::defaultId(), Section::create(['title' => 'X', 'order_index' => 1])->tenant_id);
    }

    public function test_super_admin_gets_no_tenant(): void
    {
        $u = User::factory()->create(['role' => 'super_admin']);
        $this->assertNull($u->tenant_id);
    }

    public function test_consecutive_real_tokens_from_two_tenants(): void
    {
        $a = User::factory()->create(['role' => 'trainee']);
        $b = User::factory()->create(['role' => 'trainee', 'tenant_id' => Tenant::factory()->create()->id]);
        $this->withToken($a->createToken('mobile')->plainTextToken)->getJson('/api/auth/me')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($b->createToken('mobile')->plainTextToken)->getJson('/api/sections/tree')->assertOk();
    }

    public function test_user_without_tenant_gets_403_on_tenant_routes(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']), 'sanctum')
            ->getJson('/api/sections/tree')->assertStatus(403);
    }

    public function test_suspended_tenant_token_gets_403(): void
    {
        $t = Tenant::factory()->suspended()->create();
        $this->actingAs(User::factory()->create(['tenant_id' => $t->id]), 'sanctum')
            ->getJson('/api/sections/tree')->assertStatus(403);
    }
}
