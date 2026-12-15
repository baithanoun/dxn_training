<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AppConfigTest extends TestCase
{
    use RefreshDatabase;

    private string $publicDir;

    protected function setUp(): void
    {
        parent::setUp();
        // Keep the tests independent of any real published APK in public/downloads.
        $this->publicDir = sys_get_temp_dir().'/dxn-config-public-'.uniqid();
        File::ensureDirectoryExists($this->publicDir.'/downloads');
        $this->app->usePublicPath($this->publicDir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publicDir);
        parent::tearDown();
    }

    public function test_config_is_public(): void
    {
        $this->getJson('/api/app/config')->assertOk();
    }

    public function test_config_returns_only_whitelisted_keys(): void
    {
        $keys = array_keys($this->getJson('/api/app/config')->assertOk()->json());
        sort($keys);

        $this->assertSame([
            'appDownloadUrl', 'appName', 'appVersion', 'appVersionCode', 'brandPrimaryColor', 'brandSecondaryColor', 'logoUrl', 'maintenanceMode', 'requiresMemberId', 'teamBio', 'teamCode', 'teamName', 'teamTagline', 'teamWelcome',
        ], $keys);
    }

    public function test_download_link_and_version_are_editable_and_public(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum')
            ->putJson('/api/admin/settings', [
                'app_download_url' => 'https://example.org/app.apk',
                'app_version' => '1.2.0',
            ])->assertOk();

        $config = $this->getJson('/api/app/config')->assertOk()->json();
        $this->assertSame('https://example.org/app.apk', $config['appDownloadUrl']);
        $this->assertSame('1.2.0', $config['appVersion']);
    }

    public function test_download_link_must_be_https(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum')
            ->putJson('/api/admin/settings', ['app_download_url' => 'javascript:alert(1)'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('app_download_url');

        $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum')
            ->putJson('/api/admin/settings', ['app_download_url' => 'http://example.org/app.apk'])
            ->assertStatus(422);
    }

    public function test_download_link_defaults_to_null(): void
    {
        $this->assertNull($this->getJson('/api/app/config')->assertOk()->json('appDownloadUrl'));
    }

    public function test_config_reflects_updated_settings(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum')
            ->putJson('/api/admin/settings', [
                'app_name' => 'My App',
                'team_name' => 'My Team',
                'team_tagline' => 'My Tagline',
                'team_bio' => 'My Bio',
                'team_welcome' => 'My Welcome',
            ])->assertOk();

        $config = $this->getJson('/api/app/config')->assertOk()->json();

        $this->assertSame('My App', $config['appName']);
        $this->assertSame('My Team', $config['teamName']);
        $this->assertSame('My Tagline', $config['teamTagline']);
        $this->assertSame('My Bio', $config['teamBio']);
        $this->assertSame('My Welcome', $config['teamWelcome']);
        $this->assertFalse($config['maintenanceMode']);
    }

    public function test_html_bio_returned_raw(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum')
            ->putJson('/api/admin/settings', ['team_bio' => '<script>x</script>'])
            ->assertOk();

        $this->assertSame(
            '<script>x</script>',
            $this->getJson('/api/app/config')->assertOk()->json('teamBio'),
        );
    }

    public function test_config_available_during_maintenance(): void
    {
        Setting::create(['key' => 'maintenance_mode', 'value' => true]);

        $config = $this->getJson('/api/app/config')->assertOk()->json();
        $this->assertTrue($config['maintenanceMode']);

        $this->actingAs(User::factory()->create(['role' => 'trainee']), 'sanctum')
            ->getJson('/api/sections/tree')->assertStatus(503);
    }

    public function test_config_by_team_code_returns_that_tenant_branding(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'tajweed']);
        Setting::put('team_name', 'دار التجويد', $tenant->id);
        Setting::put('requires_member_id', false, $tenant->id);
        Setting::put('logo_url', 'https://example.org/tajweed-logo.png', $tenant->id);
        Setting::put('brand_primary_color', '#7a1e3f', $tenant->id);
        Setting::put('brand_secondary_color', '#2e7d6b', $tenant->id);

        $this->getJson('/api/app/config?team=tajweed')
            ->assertOk()
            ->assertJsonPath('teamName', 'دار التجويد')
            ->assertJsonPath('teamCode', 'tajweed')
            ->assertJsonPath('requiresMemberId', false)
            ->assertJsonPath('logoUrl', 'https://example.org/tajweed-logo.png')
            ->assertJsonPath('brandPrimaryColor', '#7a1e3f')
            ->assertJsonPath('brandSecondaryColor', '#2e7d6b');
    }

    public function test_unknown_team_code_404(): void
    {
        $this->getJson('/api/app/config?team=nope')
            ->assertStatus(404)
            ->assertJson(['message' => 'كود الجهة غير صحيح']);
    }

    public function test_config_without_team_unchanged_for_default(): void
    {
        $this->getJson('/api/app/config')
            ->assertOk()
            ->assertJsonPath('teamCode', 'dxn')
            ->assertJsonPath('requiresMemberId', true);
    }
}
