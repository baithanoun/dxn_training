<?php

namespace Tests\Feature\Admin;

use App\Models\Level;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Skill;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_defaults_returned(): void
    {
        $settings = $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/admin/settings')
            ->assertOk()->json();

        $this->assertSame('حكاية تميّز', $settings['app_name']);
        $this->assertSame('ar', $settings['default_language']);
        $this->assertFalse($settings['maintenance_mode']);
        $this->assertSame(20, $settings['xp_lesson_default']);
        $this->assertSame(3, $settings['hearts_default']);
        $this->assertSame(1.5, $settings['xp_first_try_multiplier']);
        $this->assertSame(0.25, $settings['xp_replay_ratio']);
        $this->assertSame(60, $settings['session_minutes']);
        $this->assertSame(10, $settings['quiz_rate_limit_per_minute']);
        $this->assertSame('sequential', $settings['unlock_mode']);
        $this->assertCount(25, $settings);
    }

    public function test_defaults_include_team_keys(): void
    {
        $this->assertSame('حكاية تميّز', Setting::DEFAULTS['team_name']);
        $this->assertSame('لأن كل طموح يستحق أن يُروى!', Setting::DEFAULTS['team_tagline']);
        $this->assertSame(
            'في حكاية تميّز، نجمع بين ثقافة الحياة الصحية مع DXN وقوة العمل الجماعي الذكي عبر الإنترنت. نوفّر بيئة تدريبية داعمة ترافق كل متدرب ومتدربة من البداية حتى الاحتراف، لبناء مشروع خاص بمرونة تامة، ولتصبح كل حكاية قادمة حكاية تميّز.',
            Setting::DEFAULTS['team_bio'],
        );
        $this->assertSame('أهلاً بك في عائلتك الثانية.. رحلتك نحو التميّز تبدأ الآن!', Setting::DEFAULTS['team_welcome']);
    }

    public function test_team_bio_max_1000(): void
    {
        $admin = $this->admin();
        $response = $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/settings', ['team_bio' => str_repeat('a', 1001)])
            ->assertStatus(422)->assertJsonValidationErrors('team_bio');

        $this->assertNotSame('مفتاح غير معروف', $response->json('errors.team_bio.0'));

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/settings', ['team_bio' => str_repeat('a', 1000)])
            ->assertOk();
    }

    public function test_invalid_value_422(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/admin/settings', ['hearts_default' => 0])
            ->assertStatus(422)->assertJsonValidationErrors('hearts_default');
    }

    public function test_unknown_key_422(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/admin/settings', ['foo' => 1])
            ->assertStatus(422);
    }

    public function test_maintenance_blocks_mobile_not_admin(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/settings', ['maintenance_mode' => true])
            ->assertOk();

        $this->actingAs(User::factory()->create(['role' => 'trainee']), 'sanctum')
            ->getJson('/api/sections/tree')->assertStatus(503);

        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/settings')->assertOk();
    }

    public function test_update_invalidates_cached_settings(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/settings')->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/settings', ['xp_lesson_default' => 33])
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('xp_lesson_default', 33);
    }

    public function test_completion_limiter_honors_setting(): void
    {
        $section = Section::create(['title' => 'S', 'order_index' => 1, 'status' => 'published']);
        $skill = Skill::create(['section_id' => $section->id, 'title' => 'K', 'order_index' => 1, 'status' => 'published']);
        $level = Level::create([
            'skill_id' => $skill->id, 'title' => 'L', 'type' => 'lesson',
            'order_index' => 1, 'status' => 'published',
        ]);
        $user = User::factory()->create(['role' => 'trainee']);

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/admin/settings', ['quiz_rate_limit_per_minute' => 1])
            ->assertOk();

        $this->actingAs($user, 'sanctum')->postJson("/api/levels/{$level->id}/complete", [])
            ->assertOk();
        $this->postJson("/api/levels/{$level->id}/complete", [])
            ->assertStatus(429);
    }

    public function test_settings_are_isolated_per_tenant(): void
    {
        $tenantB = Tenant::factory()->create(['code' => 'tajweed']);
        $adminA = $this->admin();
        $adminB = User::factory()->create(['role' => 'admin', 'tenant_id' => $tenantB->id]);

        $this->actingAs($adminB, 'sanctum')
            ->putJson('/api/admin/settings', ['team_name' => 'دار التجويد'])
            ->assertOk();

        $this->actingAs($adminA, 'sanctum')
            ->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('team_name', 'حكاية تميّز');

        $this->actingAs($adminB, 'sanctum')
            ->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('team_name', 'دار التجويد');
    }

    public function test_non_default_tenant_cannot_write_global_keys(): void
    {
        $tenantB = Tenant::factory()->create(['code' => 'tajweed']);
        $adminB = User::factory()->create(['role' => 'admin', 'tenant_id' => $tenantB->id]);

        $this->actingAs($adminB, 'sanctum')
            ->putJson('/api/admin/settings', ['app_version' => '9.9.9'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('app_version');
    }

    public function test_global_keys_are_read_from_default_tenant(): void
    {
        // Isolate from any real published APK manifest (same pattern as AppConfigTest).
        $publicDir = sys_get_temp_dir().'/dxn-config-public-'.uniqid();
        File::ensureDirectoryExists($publicDir.'/downloads');
        $this->app->usePublicPath($publicDir);

        try {
            Tenant::factory()->create(['code' => 'tajweed']);

            $this->actingAs($this->admin(), 'sanctum')
                ->putJson('/api/admin/settings', ['app_version' => '2.0.0'])
                ->assertOk();

            $this->getJson('/api/app/config?team=tajweed')
                ->assertOk()
                ->assertJsonPath('appVersion', '2.0.0');
        } finally {
            File::deleteDirectory($publicDir);
        }
    }

    public function test_requires_member_id_and_logo_url_round_trip(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/settings', [
                'requires_member_id' => false,
                'logo_url' => 'https://example.org/logo.png',
            ])->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('requires_member_id', false)
            ->assertJsonPath('logo_url', 'https://example.org/logo.png');
    }

    public function test_brand_palette_round_trip_and_validation(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/settings', [
                'brand_primary_color' => '#7a1e3f',
                'brand_secondary_color' => '#2e7d6b',
            ])->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('brand_primary_color', '#7a1e3f')
            ->assertJsonPath('brand_secondary_color', '#2e7d6b');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/settings', ['brand_primary_color' => 'purple'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('brand_primary_color');
    }
}
