<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedWith(?string $email, ?string $password): void
    {
        config(['app.admin_email' => $email, 'app.admin_password' => $password]);
        $this->seed(AdminSeeder::class);
    }

    public function test_creates_admin_from_cleaned_values(): void
    {
        $this->seedWith('  Owner@Example.org ', ' "secret-123" ');

        $user = User::where('email', 'owner@example.org')->first();
        $this->assertNotNull($user);
        $this->assertSame('admin', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('secret-123', $user->password));
    }

    public function test_cleaned_admin_can_log_in(): void
    {
        $this->seedWith(' owner@example.org', "'secret-123'");

        $this->postJson('/api/auth/login', ['login' => 'owner@example.org', 'password' => 'secret-123'])
            ->assertOk();
    }

    public function test_placeholder_values_create_nothing(): void
    {
        $this->seedWith('<بريد المدير>', '<كلمة مرور قوية مؤقتة>');
        $this->seedWith('owner@example.org', '<كلمة مرور قوية مؤقتة>');
        $this->seedWith('owner@example.org', 'short');

        $this->assertSame(0, User::count());
    }

    public function test_existing_admin_password_is_reset(): void
    {
        $this->seedWith('owner@example.org', 'first-pass-1');
        $this->seedWith('owner@example.org', 'second-pass-2');

        $this->assertSame(1, User::count());
        $this->assertTrue(Hash::check('second-pass-2', User::first()->password));
    }

    public function test_manual_password_change_survives_reseed_with_same_env(): void
    {
        $this->seedWith('owner@example.org', 'first-pass-1');

        $user = User::firstOrFail();
        $user->password = 'manual-pass-3';
        $user->save();

        // Same ADMIN_PASSWORD as before: the seeder must not overwrite the UI password.
        $this->seedWith('owner@example.org', 'first-pass-1');

        $this->assertTrue(Hash::check('manual-pass-3', $user->fresh()->password));
    }
}
