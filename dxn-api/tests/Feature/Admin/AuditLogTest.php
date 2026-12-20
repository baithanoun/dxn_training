<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_mutating_admin_request_is_logged_with_redacted_password(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/users', [
            'fullName' => 'Logged user',
            'email' => 'logged@example.test',
            'password' => 'super-secret-1',
            'role' => 'trainee',
        ])->assertCreated();

        $log = AuditLog::firstOrFail();
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame('POST', $log->method);
        $this->assertSame('api/admin/users', $log->path);
        $this->assertSame(201, $log->status);
        $this->assertSame('[redacted]', $log->payload['password']);
        $this->assertSame('Logged user', $log->payload['fullName']);
    }

    public function test_update_records_the_target_id(): void
    {
        $admin = $this->admin();
        $member = User::factory()->create(['role' => 'trainee']);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/admin/users/{$member->id}", ['fullName' => 'Renamed'])
            ->assertOk();

        $log = AuditLog::where('method', 'PUT')->firstOrFail();
        $this->assertSame((string) $member->id, $log->target_id);
        $this->assertSame(200, $log->status);
    }

    public function test_read_requests_are_not_logged(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/users')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/settings')->assertOk();

        $this->assertSame(0, AuditLog::count());
    }

    public function test_pruning_removes_entries_older_than_a_year(): void
    {
        $old = AuditLog::create([
            'method' => 'PUT', 'path' => 'api/admin/settings', 'status' => 200,
            'created_at' => now()->subDays(400),
        ]);
        $recent = AuditLog::create([
            'method' => 'PUT', 'path' => 'api/admin/settings', 'status' => 200,
            'created_at' => now()->subDays(10),
        ]);

        $this->artisan('audit:prune')->assertExitCode(0);

        $this->assertDatabaseMissing('audit_logs', ['id' => $old->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $recent->id]);
    }

    public function test_listing_returns_newest_first_for_admins_only(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/settings', ['xp_lesson_default' => 25])
            ->assertOk();

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/audit-logs')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.method', 'PUT')
            ->assertJsonPath('data.0.actorName', $admin->name);

        $this->assertSame((string) $admin->id, $response->json('data.0.actorId'));

        $trainee = User::factory()->create(['role' => 'trainee']);
        $this->actingAs($trainee, 'sanctum')->getJson('/api/admin/audit-logs')->assertForbidden();
    }

    public function test_every_password_field_is_redacted(): void
    {
        $this->actingAs($this->admin(), 'sanctum')->putJson('/api/admin/settings', [
            'currentPassword' => 'secret-a', 'newPassword' => 'secret-b', 'manager_password' => 'secret-c',
        ])->assertStatus(422);

        $this->assertStringNotContainsString('secret-', json_encode(AuditLog::firstOrFail()->payload));
    }
}
