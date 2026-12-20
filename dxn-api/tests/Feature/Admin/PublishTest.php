<?php

namespace Tests\Feature\Admin;

use App\Models\Level;
use App\Models\Section;
use App\Models\Skill;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublishTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): static
    {
        return $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum');
    }

    private function section(array $a = []): Section
    {
        return Section::create($a + ['title' => 'S', 'order_index' => 1, 'status' => 'draft']);
    }

    private function skill(Section $s, array $a = []): Skill
    {
        return Skill::create($a + ['section_id' => $s->id, 'title' => 'K', 'order_index' => 1, 'status' => 'draft']);
    }

    private function level(Skill $k, string $type = 'lesson', bool $withContent = true, array $a = []): Level
    {
        $level = Level::create($a + ['skill_id' => $k->id, 'title' => "L $type", 'type' => $type, 'order_index' => 1, 'status' => 'draft']);
        if ($withContent) {
            $type === 'lesson'
                ? $level->cards()->create(['title' => 'C', 'body' => 'B', 'order_index' => 1])
                : $level->rounds()->create(['prompt' => 'P', 'initial_trust' => 50, 'order_index' => 1]);
        }

        return $level;
    }

    private function assertStatus(string $expected, Section|Skill|Level ...$models): void
    {
        foreach ($models as $model) {
            $this->assertSame($expected, $model->fresh()->status, $model::class.' '.$model->title);
        }
    }

    public function test_publishes_section_skills_and_levels_with_content(): void
    {
        $s = $this->section();
        $k1 = $this->skill($s);
        $k2 = $this->skill($s, ['order_index' => 2]);
        $lesson = $this->level($k1);
        $quiz = $this->level($k2, 'quiz');

        $this->admin()->postJson("/api/admin/sections/{$s->id}/publish")
            ->assertOk()
            ->assertExactJson(['publishedLevels' => 2, 'skipped' => []]);

        $this->assertStatus('published', $s, $k1, $k2, $lesson, $quiz);
    }

    public function test_skips_empty_levels_and_reports_them(): void
    {
        $s = $this->section();
        $k = $this->skill($s);
        $ready = $this->level($k);
        $emptyLesson = $this->level($k, 'lesson', false, ['order_index' => 2]);
        $emptyQuiz = $this->level($k, 'quiz', false, ['order_index' => 3]);

        $this->admin()->postJson("/api/admin/sections/{$s->id}/publish")
            ->assertOk()
            ->assertExactJson(['publishedLevels' => 1, 'skipped' => [
                ['levelId' => (string) $emptyLesson->id, 'title' => 'L lesson', 'reason' => 'بلا بطاقات'],
                ['levelId' => (string) $emptyQuiz->id, 'title' => 'L quiz', 'reason' => 'بلا أسئلة'],
            ]]);

        $this->assertStatus('published', $s, $k, $ready);
        $this->assertStatus('draft', $emptyLesson, $emptyQuiz);
    }

    public function test_skill_without_publishable_levels_keeps_its_status(): void
    {
        $s = $this->section();
        $ready = $this->skill($s);
        $empty = $this->skill($s, ['order_index' => 2]);
        $this->level($ready);
        $this->level($empty, 'lesson', false);

        $this->admin()->postJson("/api/admin/sections/{$s->id}/publish")->assertOk();

        $this->assertStatus('published', $s, $ready);
        $this->assertStatus('draft', $empty);
    }

    public function test_section_with_no_content_is_422_and_unchanged(): void
    {
        $s = $this->section();
        $k = $this->skill($s);
        $l = $this->level($k, 'lesson', false);

        $this->admin()->postJson("/api/admin/sections/{$s->id}/publish")
            ->assertStatus(422)
            ->assertJsonPath('message', 'لا يوجد في الحقيبة أي مستوى فيه محتوى. أضف بطاقة أو سؤالاً أولاً.');

        $this->assertStatus('draft', $s, $k, $l);
    }

    public function test_already_published_section_returns_zero(): void
    {
        $s = $this->section(['status' => 'published']);
        $k = $this->skill($s, ['status' => 'published']);
        $l = $this->level($k, 'lesson', true, ['status' => 'published']);

        $this->admin()->postJson("/api/admin/sections/{$s->id}/publish")
            ->assertOk()
            ->assertExactJson(['publishedLevels' => 0, 'skipped' => []]);

        $this->assertStatus('published', $s, $k, $l);
    }

    public function test_published_level_under_draft_parents_becomes_visible(): void
    {
        $s = $this->section();
        $k = $this->skill($s);
        $this->level($k, 'lesson', true, ['status' => 'published']);

        $this->admin()->postJson("/api/admin/sections/{$s->id}/publish")->assertOk()->assertJsonPath('publishedLevels', 0);

        $this->assertStatus('published', $s, $k);
    }

    public function test_other_tenant_section_is_404(): void
    {
        $other = Tenant::create(['name' => 'Other', 'code' => 'other', 'status' => 'active']);
        $s = new Section(['title' => 'Theirs', 'order_index' => 1, 'status' => 'draft']);
        $s->tenant_id = $other->id;
        $s->save();

        $this->admin()->postJson("/api/admin/sections/{$s->id}/publish")->assertNotFound();

        $this->assertDatabaseHas('sections', ['id' => $s->id, 'tenant_id' => $other->id, 'status' => 'draft']);
    }

    public function test_creating_an_empty_published_level_is_422(): void
    {
        $k = $this->skill($this->section(['status' => 'published']), ['status' => 'published']);

        $this->admin()->postJson('/api/admin/levels', [
            'skillId' => (string) $k->id, 'title' => 'Empty', 'type' => 'lesson', 'status' => 'published',
        ])->assertStatus(422)->assertJsonValidationErrors('status');

        $this->assertSame(0, Level::count());
    }

    public function test_skill_publishes_only_its_own_levels(): void
    {
        $s = $this->section(['status' => 'published']);
        $k = $this->skill($s);
        $sibling = $this->skill($s, ['order_index' => 2]);
        $ready = $this->level($k);
        $empty = $this->level($k, 'quiz', false, ['order_index' => 2]);
        $other = $this->level($sibling);

        $this->admin()->postJson("/api/admin/skills/{$k->id}/publish")
            ->assertOk()
            ->assertExactJson(['publishedLevels' => 1, 'skipped' => [
                ['levelId' => (string) $empty->id, 'title' => 'L quiz', 'reason' => 'بلا أسئلة'],
            ]]);

        $this->assertStatus('published', $k, $ready);
        $this->assertStatus('draft', $empty, $sibling, $other);
    }

    public function test_skill_without_content_or_under_a_draft_section_is_422_and_unchanged(): void
    {
        $empty = $this->skill($this->section(['status' => 'published']));
        $this->admin()->postJson("/api/admin/skills/{$empty->id}/publish")->assertStatus(422)
            ->assertJsonPath('message', 'لا يوجد في المهارة أي مستوى فيه محتوى. أضف بطاقة أو سؤالاً أولاً.');

        $hidden = $this->skill($this->section());
        $level = $this->level($hidden);
        $this->postJson("/api/admin/skills/{$hidden->id}/publish")->assertStatus(422)
            ->assertJsonPath('message', 'انشر القسم أولاً، فالمهارة لا تظهر للمتدربين داخل قسم مسودة.');

        $this->assertStatus('draft', $empty, $hidden, $level);
    }

    public function test_other_tenant_skill_is_404(): void
    {
        $k = $this->skill($this->section(['status' => 'published']));
        $k->forceFill(['tenant_id' => Tenant::create(['name' => 'Other', 'code' => 'other', 'status' => 'active'])->id])->save();

        $this->admin()->postJson("/api/admin/skills/{$k->id}/publish")->assertNotFound();
    }

    public function test_publish_requires_admin(): void
    {
        $s = $this->section();
        $this->actingAs(User::factory()->create(['role' => 'trainee']), 'sanctum')
            ->postJson("/api/admin/sections/{$s->id}/publish")->assertForbidden();
    }
}
