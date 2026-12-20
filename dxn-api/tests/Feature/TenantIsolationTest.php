<?php

namespace Tests\Feature;

use App\Models\AnalyticsEvent;
use App\Models\CardMedia;
use App\Models\Certificate;
use App\Models\LessonCard;
use App\Models\Level;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Skill;
use App\Models\Tenant;
use App\Models\User;
use App\Support\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{tenant: Tenant|null, section: Section, skill: Skill, level: Level, admin: User, leader: User, trainee: User} */
    private function makeTenantContent(?string $code, string $sectionTitle): array
    {
        $tenant = $code === null ? null : Tenant::factory()->create(['code' => $code]);
        app(CurrentTenant::class)->set($tenant?->id);

        $section = Section::create(['title' => $sectionTitle, 'order_index' => 1, 'status' => 'published']);
        $skill = Skill::create(['section_id' => $section->id, 'title' => 'مهارة', 'order_index' => 1, 'status' => 'published']);
        $level = Level::create([
            'skill_id' => $skill->id, 'title' => 'مستوى', 'type' => 'quiz',
            'order_index' => 1, 'status' => 'published',
        ]);
        $admin = User::factory()->create(['role' => 'admin', 'tenant_id' => $tenant?->id]);
        $leader = User::factory()->create(['role' => 'leader', 'tenant_id' => $tenant?->id]);
        $trainee = User::factory()->create(['role' => 'trainee', 'tenant_id' => $tenant?->id, 'sponsor_id' => $leader->id]);

        app(CurrentTenant::class)->set(null);

        return compact('tenant', 'section', 'skill', 'level', 'admin', 'leader', 'trainee');
    }

    public function test_admin_content_tree_shows_only_own_tenant(): void
    {
        $a = $this->makeTenantContent(null, 'قسم ألف');
        $b = $this->makeTenantContent('tajweed', 'قسم التجويد باء');

        $this->actingAs($a['admin'], 'sanctum')
            ->getJson('/api/admin/content/tree')
            ->assertOk()
            ->assertJsonFragment(['title' => 'قسم ألف'])
            ->assertJsonMissing(['title' => 'قسم التجويد باء']);
    }

    public function test_admin_cannot_read_update_or_delete_other_tenant_content(): void
    {
        $a = $this->makeTenantContent(null, 'قسم ألف');
        $b = $this->makeTenantContent('tajweed', 'قسم التجويد باء');

        $this->actingAs($a['admin'], 'sanctum')->getJson("/api/admin/levels/{$b['level']->id}")->assertStatus(404);
        $this->actingAs($a['admin'], 'sanctum')->putJson("/api/admin/levels/{$b['level']->id}", [
            'title' => 'مخترق', 'type' => 'quiz', 'status' => 'draft',
        ])->assertStatus(404);
        $this->actingAs($a['admin'], 'sanctum')->deleteJson("/api/admin/levels/{$b['level']->id}")->assertStatus(404);
        $this->actingAs($a['admin'], 'sanctum')->putJson("/api/admin/sections/{$b['section']->id}", [
            'title' => 'مخترق', 'status' => 'draft',
        ])->assertStatus(404);
        $this->actingAs($a['admin'], 'sanctum')->putJson("/api/admin/levels/{$b['level']->id}/cards", [
            'cards' => [['title' => 'x', 'body' => 'y']],
        ])->assertStatus(404);
        $this->actingAs($a['admin'], 'sanctum')->putJson("/api/admin/levels/{$b['level']->id}/rounds", [
            'rounds' => [[
                'prompt' => 'P', 'initialTrust' => 50,
                'options' => [['text' => 'A', 'isCorrect' => true, 'isNeutral' => false, 'trustImpact' => 1]],
            ]],
        ])->assertStatus(404);

        $this->assertDatabaseHas('levels', ['id' => $b['level']->id, 'title' => 'مستوى']);
        $this->assertDatabaseHas('sections', ['id' => $b['section']->id, 'title' => 'قسم التجويد باء']);
    }

    public function test_admin_cannot_attach_to_other_tenant_parent(): void
    {
        $a = $this->makeTenantContent(null, 'قسم ألف');
        $b = $this->makeTenantContent('tajweed', 'قسم التجويد باء');

        $this->actingAs($a['admin'], 'sanctum')->postJson('/api/admin/skills', [
            'title' => 'مهارة جديدة', 'sectionId' => $b['section']->id,
        ])->assertStatus(422)->assertJsonValidationErrors('sectionId');

        $this->actingAs($a['admin'], 'sanctum')->postJson('/api/admin/levels', [
            'title' => 'مستوى جديد', 'type' => 'quiz', 'skillId' => $b['skill']->id,
        ])->assertStatus(422)->assertJsonValidationErrors('skillId');

        $this->actingAs($a['admin'], 'sanctum')->putJson("/api/admin/sections/{$a['section']->id}", [
            'title' => 'قسم ألف', 'requiredSectionId' => $b['section']->id,
        ])->assertStatus(422)->assertJsonValidationErrors('requiredSectionId');
    }

    public function test_reorder_rejects_other_tenant_ids(): void
    {
        $a = $this->makeTenantContent(null, 'قسم ألف');
        $b = $this->makeTenantContent('tajweed', 'قسم التجويد باء');

        $this->actingAs($a['admin'], 'sanctum')->postJson('/api/admin/reorder', [
            'type' => 'sections',
            'ids' => [(string) $a['section']->id, (string) $b['section']->id],
        ])->assertStatus(422);
    }

    public function test_admin_users_scoped(): void
    {
        $a = $this->makeTenantContent(null, 'قسم ألف');
        $b = $this->makeTenantContent('tajweed', 'قسم التجويد باء');

        $index = $this->actingAs($a['admin'], 'sanctum')->getJson('/api/admin/users')->assertOk();
        $emails = collect($index->json('data'))->pluck('email')->all();
        $this->assertNotContains($b['trainee']->email, $emails);

        $this->actingAs($a['admin'], 'sanctum')
            ->getJson("/api/admin/users/{$b['trainee']->id}")->assertStatus(404);
        $this->actingAs($a['admin'], 'sanctum')
            ->putJson("/api/admin/users/{$b['trainee']->id}", ['fullName' => 'مخترق'])->assertStatus(404);

        $this->actingAs($a['admin'], 'sanctum')->postJson('/api/admin/users', [
            'fullName' => 'جديد', 'email' => 'new-a@example.org', 'password' => 'secret123',
            'role' => 'trainee', 'leaderId' => $b['leader']->id,
        ])->assertStatus(422)->assertJsonValidationErrors('leaderId');

        $export = $this->actingAs($a['admin'], 'sanctum')->get('/api/admin/users/export')->assertOk();
        $this->assertStringNotContainsString($b['trainee']->email, $export->getContent());
    }

    public function test_admin_dashboard_and_certificates_scoped(): void
    {
        $a = $this->makeTenantContent(null, 'قسم ألف');
        $b = $this->makeTenantContent('tajweed', 'قسم التجويد باء');

        Certificate::create([
            'user_id' => $b['trainee']->id, 'section_id' => $b['section']->id,
            'code' => 'CERT-B', 'issued_at' => now(),
        ]);

        $this->actingAs($a['admin'], 'sanctum')
            ->getJson('/api/admin/certificates')
            ->assertOk()
            ->assertJsonMissing(['sectionId' => (string) $b['section']->id]);

        $this->actingAs($a['admin'], 'sanctum')
            ->getJson('/api/admin/teams')
            ->assertOk()
            ->assertJsonMissing(['leaderName' => $b['leader']->name]);

        $before = $this->actingAs($a['admin'], 'sanctum')
            ->getJson('/api/admin/analytics')->assertOk()->json('funnel.2.value');

        app(CurrentTenant::class)->set($b['tenant']->id);
        AnalyticsEvent::create([
            'user_id' => $b['trainee']->id,
            'event_name' => 'level_completed',
            'level_id' => $b['level']->id,
            'created_at' => now(),
        ]);
        app(CurrentTenant::class)->set(null);

        $after = $this->actingAs($a['admin'], 'sanctum')
            ->getJson('/api/admin/analytics')->assertOk()->json('funnel.2.value');

        $this->assertSame($before, $after);
    }

    public function test_mobile_tree_progress_and_completion_scoped(): void
    {
        $a = $this->makeTenantContent(null, 'قسم ألف');
        $b = $this->makeTenantContent('tajweed', 'قسم التجويد باء');

        $this->actingAs($a['trainee'], 'sanctum')
            ->getJson('/api/sections/tree')
            ->assertOk()
            ->assertJsonMissing(['title' => 'قسم التجويد باء']);

        $this->actingAs($a['trainee'], 'sanctum')
            ->postJson("/api/levels/{$b['level']->id}/complete", ['answers' => []])
            ->assertStatus(404);

        $this->actingAs($a['admin'], 'sanctum')
            ->getJson("/api/users/{$b['trainee']->id}/progress")
            ->assertStatus(404);
    }

    public function test_events_with_other_tenant_level_rejected(): void
    {
        $a = $this->makeTenantContent(null, 'قسم ألف');
        $b = $this->makeTenantContent('tajweed', 'قسم التجويد باء');

        $this->actingAs($a['trainee'], 'sanctum')
            ->postJson('/api/events', [
                'events' => [['eventName' => 'level_started', 'levelId' => $b['level']->id]],
            ])->assertStatus(422);
    }

    public function test_media_upload_goes_to_tenant_folder(): void
    {
        Storage::fake('public');
        $b = $this->makeTenantContent('tajweed', 'قسم التجويد باء');

        $response = $this->actingAs($b['admin'], 'sanctum')
            ->postJson('/api/admin/media', ['file' => UploadedFile::fake()->image('a.jpg')])
            ->assertCreated();

        $this->assertStringContainsString('/media/'.$b['tenant']->id.'/', $response->json('url'));
    }

    public function test_audit_log_shows_only_own_tenant_actions(): void
    {
        $a = $this->makeTenantContent(null, 'قسم ألف');
        $b = $this->makeTenantContent('tajweed', 'قسم التجويد باء');
        $this->actingAs($a['admin'], 'sanctum')->putJson("/api/admin/sections/{$a['section']->id}", ['title' => 'جديد'])->assertOk();

        $this->actingAs($b['admin'], 'sanctum')->getJson('/api/admin/audit-logs')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($a['admin'], 'sanctum')->getJson('/api/admin/audit-logs')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_admin_cannot_touch_other_tenant_card_media(): void
    {
        Storage::fake('public');
        $a = $this->makeTenantContent(null, 'قسم ألف');
        $b = $this->makeTenantContent('tajweed', 'قسم التجويد باء');
        $card = LessonCard::create(['level_id' => $a['level']->id, 'title' => 't', 'body' => 'b', 'order_index' => 1]);
        $media = CardMedia::create(['card_id' => $card->id, 'type' => 'image', 'url' => 'https://x.test/a.png', 'order_index' => 0]);

        $this->actingAs($b['admin'], 'sanctum')->deleteJson("/api/admin/media/{$media->id}")->assertStatus(404);
        $this->assertDatabaseHas('card_media', ['id' => $media->id]);
        $this->actingAs($b['admin'], 'sanctum')
            ->post('/api/admin/media', ['file' => UploadedFile::fake()->image('a.png'), 'card_id' => $card->id], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_tenant_does_not_inherit_default_tenant_settings(): void
    {
        $a = $this->makeTenantContent(null, 'قسم ألف');
        $b = $this->makeTenantContent('tajweed', 'قسم التجويد باء');
        Setting::put('maintenance_mode', true, Tenant::defaultId());

        $this->actingAs($b['trainee'], 'sanctum')->getJson('/api/sections/tree')->assertOk();
        $this->actingAs($a['trainee'], 'sanctum')->getJson('/api/sections/tree')->assertStatus(503);
    }

    public function test_app_config_uses_signed_in_users_tenant(): void
    {
        $b = $this->makeTenantContent('tajweed', 'قسم التجويد باء');
        Setting::put('app_name', 'جهة التجويد', $b['tenant']->id);
        $token = $b['trainee']->createToken('mobile')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/app/config')
            ->assertOk()->assertJsonPath('teamCode', 'tajweed')->assertJsonPath('appName', 'جهة التجويد');
    }

    public function test_cached_reports_are_not_shared_between_tenants(): void
    {
        $a = $this->makeTenantContent(null, 'قسم ألف');
        $b = $this->makeTenantContent('tajweed', 'قسم التجويد باء');
        app(CurrentTenant::class)->set($b['tenant']->id);
        AnalyticsEvent::create(['user_id' => $b['trainee']->id, 'event_name' => 'level_completed', 'level_id' => $b['level']->id, 'created_at' => now()]);
        app(CurrentTenant::class)->set(null);

        // Same dates and filters, requested one right after the other while the first answer is still cached.
        $this->actingAs($b['admin'], 'sanctum')->getJson('/api/admin/analytics')->assertOk()->assertJsonPath('funnel.2.value', 1);
        $this->actingAs($a['admin'], 'sanctum')->getJson('/api/admin/analytics')->assertOk()->assertJsonPath('funnel.2.value', 0);

        $this->actingAs($b['admin'], 'sanctum')->getJson('/api/admin/dashboard/overview')->assertOk()->assertJsonPath('bagsProgress.*.title', ['قسم التجويد باء']);
        $this->actingAs($a['admin'], 'sanctum')->getJson('/api/admin/dashboard/overview')->assertOk()->assertJsonPath('bagsProgress.*.title', ['قسم ألف']);
    }
}
