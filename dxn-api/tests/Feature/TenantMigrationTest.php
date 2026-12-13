<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TenantMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_tenant_exists_after_migrations(): void
    {
        $t = Tenant::where('is_default', true)->sole();
        $this->assertSame('dxn', $t->code);
        $this->assertSame($t->id, Tenant::defaultId());
    }

    public function test_owned_tables_have_tenant_id(): void
    {
        foreach (['users', 'sections', 'skills', 'levels', 'analytics_events'] as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'tenant_id'), $table);
        }
    }

    public function test_find_active_by_code_is_case_insensitive_and_skips_suspended(): void
    {
        Tenant::factory()->create(['code' => 'tajweed']);
        Tenant::factory()->suspended()->create(['code' => 'off']);
        $this->assertNotNull(Tenant::findActiveByCode(' TAJWEED '));
        $this->assertNull(Tenant::findActiveByCode('off'));
        $this->assertNull(Tenant::findActiveByCode(null));
    }
}
