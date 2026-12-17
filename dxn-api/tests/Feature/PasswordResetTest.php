<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_issues_temporary_password_and_user_must_change_it(): void
    {
        $trainee = User::factory()->create(['role' => 'trainee', 'email' => 't@example.test', 'password' => 'old-password']);
        $trainee->createToken('mobile');

        $temp = $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/admin/users/{$trainee->id}/reset-password")
            ->assertOk()->json('temporaryPassword');

        $this->assertSame(8, strlen($temp));
        $this->assertSame(0, $trainee->tokens()->count());
        $this->app['auth']->forgetGuards();

        $token = $this->postJson('/api/auth/login', ['login' => 't@example.test', 'password' => $temp])
            ->assertOk()->assertJsonPath('user.mustChangePassword', true)->json('token');

        $this->withToken($token)->postJson('/api/auth/change-password', ['newPassword' => 'brand-new-pass'])
            ->assertOk()->assertJsonPath('data.mustChangePassword', false);
        $this->assertTrue(Hash::check('brand-new-pass', $trainee->fresh()->password));
    }

    public function test_change_password_requires_current_password_normally(): void
    {
        $user = User::factory()->create(['role' => 'trainee', 'password' => 'old-password']);

        $this->actingAs($user, 'sanctum')->postJson('/api/auth/change-password', ['newPassword' => 'brand-new-pass'])
            ->assertStatus(422)->assertJsonValidationErrors('currentPassword');
        $this->actingAs($user, 'sanctum')->postJson('/api/auth/change-password', ['currentPassword' => 'wrong', 'newPassword' => 'brand-new-pass'])
            ->assertStatus(422);
        $this->actingAs($user, 'sanctum')->postJson('/api/auth/change-password', ['currentPassword' => 'old-password', 'newPassword' => 'brand-new-pass'])
            ->assertOk();
    }

    public function test_admin_accounts_and_other_tenants_cannot_be_reset(): void
    {
        $otherAdmin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin(), 'sanctum')->postJson("/api/admin/users/{$otherAdmin->id}/reset-password")->assertStatus(422);

        $trainee = User::factory()->create(['role' => 'trainee']);
        $this->actingAs($trainee, 'sanctum')->postJson("/api/admin/users/{$trainee->id}/reset-password")->assertForbidden();
    }
}
