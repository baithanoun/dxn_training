<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Level;
use App\Models\Section;
use App\Models\Skill;
use App\Models\Tenant;
use App\Models\User;
use App\Support\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SectionTransferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::disk('public')->put('media/a.png', 'x');
    }

    private function admin(?Tenant $tenant = null): User
    {
        $admin = User::factory()->create(['role' => 'admin'] + ($tenant ? ['tenant_id' => $tenant->id] : []));
        $this->actingAs($admin, 'sanctum');

        return $admin;
    }

    /** A published section: a lesson with an image and a YouTube video, then a final quiz. */
    private function section(): Section
    {
        $section = Section::create(['title' => 'التجويد', 'description' => 'وصف', 'certificate_title' => 'شهادة', 'bag_id' => 3, 'order_index' => 1, 'status' => 'published']);
        $skill = $section->skills()->create(['title' => 'النون', 'order_index' => 1, 'status' => 'published']);
        $lesson = $skill->levels()->create(['title' => 'درس', 'type' => 'lesson', 'pass_threshold' => 0, 'xp_reward' => 50, 'order_index' => 1, 'status' => 'published']);
        $image = Storage::disk('public')->url('media/a.png');
        $card = $lesson->cards()->create(['title' => 'بطاقة', 'body' => 'نص', 'tip' => 'نصيحة', 'media_url' => $image, 'order_index' => 1]);
        $card->media()->create(['type' => 'image', 'url' => $image, 'order_index' => 0]);
        $card->media()->create(['type' => 'youtube', 'url' => 'https://www.youtube-nocookie.com/embed/abcdefghijk', 'order_index' => 1]);
        $quiz = $skill->levels()->create(['title' => 'اختبار', 'type' => 'quiz', 'pass_threshold' => 80, 'xp_reward' => 80, 'is_final_quiz' => true, 'order_index' => 2, 'status' => 'published']);
        $round = $quiz->rounds()->create(['prompt' => 'سؤال', 'initial_trust' => 50, 'order_index' => 1]);
        $round->options()->create(['text' => 'نعم', 'is_correct' => true, 'is_neutral' => false, 'trust_impact' => 20, 'feedback' => 'أحسنت', 'xp_bonus' => 5, 'order_index' => 1]);
        $round->options()->create(['text' => 'لا', 'is_correct' => false, 'is_neutral' => false, 'trust_impact' => -20, 'order_index' => 2]);

        return $section;
    }

    private function export(Section $section): array
    {
        return $this->getJson("/api/admin/sections/{$section->id}/export")->assertOk()->json();
    }

    public function test_export_has_content_only(): void
    {
        $this->admin();
        $file = $this->export($this->section());

        $this->assertSame(1, $file['formatVersion']);
        $keys = [];
        array_walk_recursive($file, function ($v, $k) use (&$keys) {
            $keys[$k] = true;
        });
        foreach (['id', 'status', 'tenantId', 'tenant_id', 'createdAt'] as $key) {
            $this->assertArrayNotHasKey($key, $keys);
        }
    }

    public function test_a_file_imports_into_another_tenant_as_drafts_with_the_same_content(): void
    {
        $this->admin();
        $file = $this->export($this->section());
        $tenant = Tenant::factory()->create(['code' => 'other']);
        $this->admin($tenant);

        $id = $this->postJson('/api/admin/sections/import', $file)->assertCreated()
            ->assertJsonPath('title', 'التجويد')->assertJsonPath('skippedMedia', [])->json('sectionId');

        app(CurrentTenant::class)->set($tenant->id);
        $copy = Section::with('skills.levels')->findOrFail($id);
        $this->assertSame($tenant->id, $copy->tenant_id);
        $statuses = [$copy->status, $copy->skills[0]->status, ...$copy->skills[0]->levels->pluck('status')];
        $this->assertSame(['draft'], array_values(array_unique($statuses)));
        $this->assertTrue($copy->skills[0]->levels[1]->is_final_quiz);
        $this->assertSame($file, $this->export($copy));
    }

    public function test_deleting_the_original_keeps_files_the_copy_uses(): void
    {
        $this->admin();
        $section = $this->section();
        $file = $this->export($section);
        $lesson = $section->skills[0]->levels[0];
        $tenant = Tenant::factory()->create(['code' => 'other']);
        $this->admin($tenant);
        $this->postJson('/api/admin/sections/import', $file)->assertCreated();

        $this->admin();
        $this->putJson("/api/admin/levels/{$lesson->id}/cards", ['cards' => []])->assertOk();

        Storage::disk('public')->assertExists('media/a.png');
    }

    public function test_foreign_and_missing_media_are_dropped_and_reported(): void
    {
        $this->admin();
        $file = $this->export($this->section());
        $media = ['https://evil.example/storage/media/a.png', '/storage/media/missing.png', '/storage/../.env', 'javascript:alert(1)'];
        $file['section']['skills'][0]['levels'][0]['cards'][0]['media'] = [
            ...array_map(fn ($url) => ['type' => 'image', 'url' => $url], $media),
            ['type' => 'youtube', 'url' => 'https://vimeo.com/1'],
            ['type' => 'youtube', 'url' => 'https://youtu.be/abcdefghijk'],
        ];

        $response = $this->postJson('/api/admin/sections/import', $file)->assertCreated();

        $this->assertSame([...$media, 'https://vimeo.com/1'], $response->json('skippedMedia.*.url'));
        $card = Section::findOrFail($response->json('sectionId'))->skills[0]->levels[0]->cards[0];
        $this->assertSame(['https://www.youtube-nocookie.com/embed/abcdefghijk'], $card->media->pluck('url')->all());
        $this->assertNull($card->media_url);
    }

    public function test_a_bad_file_is_422_and_creates_nothing(): void
    {
        $this->admin();
        $good = $this->export($this->section());
        $level = 'section.skills.0.levels.1.';
        $cases = ['not an export' => [['hello' => 'world'], 'formatVersion']];
        $change = function (string $key, mixed $value) use ($good): array {
            Arr::set($good, $key, $value);

            return $good;
        };
        $cases['newer format'] = [$change('formatVersion', 2), 'formatVersion'];
        $cases['unknown type'] = [$change($level.'type', 'essay'), $level.'type'];
        $cases['no right answer'] = [$change($level.'rounds.0.options.0.isCorrect', false), $level.'rounds.0.options'];
        $cases['one option'] = [$change($level.'rounds.0.options', [['text' => 'x', 'isCorrect' => true, 'isNeutral' => false, 'trustImpact' => 0]]), $level.'rounds.0.options'];
        $cases['questions in a lesson'] = [$change($level.'type', 'lesson'), $level.'rounds'];
        $cases['text longer than its column'] = [$change('section.description', str_repeat('ا', 5001)), 'section.description'];
        $cases['skills is text'] = [$change('section.skills', 'x'), 'section.skills'];
        $cases['skill is text'] = [$change('section.skills', ['x']), 'section.skills.0.title'];

        foreach ($cases as $name => [$file, $errorKey]) {
            $response = $this->postJson('/api/admin/sections/import', $file);
            $this->assertSame(422, $response->status(), $name);
            $response->assertJsonValidationErrors($errorKey);
            $this->travel(1)->minutes();
        }
        $this->assertSame(1, Section::count());
    }

    public function test_an_unfinished_section_can_be_moved(): void
    {
        $this->admin();
        $section = Section::create(['title' => 'S', 'order_index' => 1, 'status' => 'draft']);
        $section->skills()->create(['title' => 'فارغة', 'order_index' => 1, 'status' => 'draft']);
        $section->skills()->create(['title' => 'K', 'order_index' => 2, 'status' => 'draft'])
            ->levels()->create(['title' => 'L', 'type' => 'quiz', 'order_index' => 1, 'status' => 'draft']);

        $this->postJson('/api/admin/sections/import', $this->export($section))->assertCreated();
        $this->assertSame(2, Level::count());
    }

    public function test_import_is_limited_to_5mb_and_large_files_do_not_fill_the_audit_log(): void
    {
        $this->admin();
        $file = $this->export($this->section());
        $card = $file['section']['skills'][0]['levels'][0]['cards'][0];
        $file['section']['skills'][0]['levels'][0]['cards'] = array_fill(0, 20, ['body' => str_repeat('ا', 5000)] + $card);
        $this->postJson('/api/admin/sections/import', $file)->assertCreated();
        $this->assertSame(['omitted'], array_keys(AuditLog::latest('id')->firstOrFail()->payload));

        $file['section']['description'] = str_repeat('a', 5 * 1024 * 1024);
        $this->postJson('/api/admin/sections/import', $file)->assertStatus(413);
    }

    public function test_every_template_can_be_used_by_any_tenant(): void
    {
        $tenant = Tenant::factory()->create(['code' => 'other']);
        $this->admin($tenant);
        $templates = $this->getJson('/api/admin/templates')->assertOk()->json();
        $this->assertNotEmpty($templates);

        foreach ($templates as $template) {
            $this->postJson("/api/admin/templates/{$template['id']}/use")->assertCreated()
                ->assertJsonPath('title', $template['title'])->assertJsonPath('skippedMedia', []);
            // The file itself also passes the import rules, so a broken template cannot ship.
            $this->postJson('/api/admin/sections/import', json_decode(file_get_contents(resource_path("templates/{$template['id']}.json")), true))->assertCreated();
        }
        $this->postJson('/api/admin/templates/nope/use')->assertNotFound();
        $this->postJson('/api/admin/templates/..%2F..%2Fcomposer/use')->assertNotFound();
    }

    public function test_duplicating_a_skill_copies_its_levels_as_drafts_after_it(): void
    {
        $this->admin();
        $section = $this->section();
        $skill = $section->skills[0];
        $next = $section->skills()->create(['title' => 'الميم', 'order_index' => 2, 'status' => 'published']);

        $id = $this->postJson("/api/admin/skills/{$skill->id}/duplicate")->assertCreated()->assertJsonPath('title', 'النون (نسخة)')->json('id');

        $this->assertSame([$skill->id, (int) $id, $next->id], $section->skills()->pluck('id')->all());
        $copy = Skill::with('levels.rounds.options', 'levels.cards.media')->findOrFail($id);
        $this->assertSame(['draft', 'draft'], $copy->levels->pluck('status')->all());
        $this->assertSame(['درس', 'اختبار'], $copy->levels->pluck('title')->all());
        $this->assertFalse($copy->levels[1]->is_final_quiz);
        $this->assertCount(2, $copy->levels[0]->cards[0]->media);
        $this->assertCount(2, $copy->levels[1]->rounds[0]->options);
        $this->assertTrue($skill->levels()->where('is_final_quiz', true)->exists());
    }

    public function test_other_tenants_content_is_404_and_trainees_are_refused(): void
    {
        $section = $this->section();
        $this->admin(Tenant::factory()->create(['code' => 'other']));
        $this->getJson("/api/admin/sections/{$section->id}/export")->assertNotFound();
        $this->postJson("/api/admin/skills/{$section->skills[0]->id}/duplicate")->assertNotFound();

        $this->actingAs(User::factory()->create(['role' => 'trainee']), 'sanctum');
        $this->getJson("/api/admin/sections/{$section->id}/export")->assertForbidden();
        $this->postJson('/api/admin/sections/import', [])->assertForbidden();
    }
}
