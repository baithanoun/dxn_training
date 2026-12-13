<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JoinPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_join_page_shows_leader_number_and_download(): void
    {
        $response = $this->get('/join/LEADER-123');

        $response->assertOk()
            ->assertSee('LEADER-123')
            ->assertSee('انضم عبر القائد')
            ->assertSee('تحميل التطبيق')
            ->assertSee('أدخل رقم القائد هذا عند التسجيل');
    }

    public function test_join_page_rejects_invalid_id(): void
    {
        $this->get('/join/bad id!')->assertNotFound();
        $this->get('/join/'.str_repeat('a', 33))->assertNotFound();
    }

    public function test_join_page_escapes_once(): void
    {
        Setting::query()->updateOrCreate(['key' => 'team_name'], ['value' => 'A & B "C"']);
        Setting::query()->updateOrCreate(['key' => 'app_download_url'], ['value' => 'https://example.org/app?a=1&b=2']);

        $response = $this->get('/join/LEADER-123');

        $response->assertOk();
        $response->assertSee('A &amp; B &quot;C&quot;', false);
        $response->assertSee('href="https://example.org/app?a=1&amp;b=2"', false);
        $response->assertDontSee('&amp;amp;', false);
    }

    public function test_tenant_join_page_shows_tenant_name(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'tajweed']);
        Setting::put('team_name', 'دار التجويد', $tenant->id);
        Setting::put('team_tagline', 'أهلاً بك', $tenant->id);

        $response = $this->get('/t/tajweed');

        $response->assertOk()
            ->assertSee('دار التجويد')
            ->assertSee('تحميل التطبيق')
            ->assertDontSee('انضم عبر القائد');
    }

    public function test_unknown_tenant_join_page_404(): void
    {
        $this->get('/t/nope')->assertNotFound();
    }

    public function test_tenant_name_is_escaped(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'tajweed']);
        Setting::put('team_name', 'A & B "C"', $tenant->id);

        $response = $this->get('/t/tajweed');

        $response->assertOk();
        $response->assertSee('A &amp; B &quot;C&quot;', false);
        $response->assertDontSee('&amp;amp;', false);
    }
}
