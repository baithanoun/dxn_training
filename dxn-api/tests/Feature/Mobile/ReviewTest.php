<?php

namespace Tests\Feature\Mobile;

use App\Models\AnalyticsEvent;
use App\Models\GameRound;
use App\Models\Level;
use App\Models\ReviewItem;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Skill;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-21 09:00:00');
        $this->user = User::factory()->create(['role' => 'trainee']);
        $this->actingAs($this->user, 'sanctum');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function level(string $type = 'quiz'): Level
    {
        $section = Section::create(['title' => 'حقيبة', 'order_index' => 1, 'status' => 'published']);
        $skill = Skill::create(['section_id' => $section->id, 'title' => 'مهارة', 'order_index' => 1, 'status' => 'published']);

        return Level::create(['skill_id' => $skill->id, 'title' => 'L', 'type' => $type, 'order_index' => 1, 'status' => 'published']);
    }

    private function round(?Level $level = null, string $prompt = 'سؤال'): GameRound
    {
        $level ??= $this->level();
        $round = $level->rounds()->create(['prompt' => $prompt, 'initial_trust' => 50, 'order_index' => 1]);
        $round->options()->create(['text' => 'أ', 'is_correct' => true, 'trust_impact' => 20, 'feedback' => 'أحسنت', 'order_index' => 1]);
        $round->options()->create(['text' => 'ب', 'is_correct' => false, 'trust_impact' => -20, 'feedback' => 'راجع الدرس', 'order_index' => 2]);

        return $round->load('options');
    }

    private function due(GameRound $round, array $attributes = []): ReviewItem
    {
        return ReviewItem::create($attributes + ['user_id' => $this->user->id, 'round_id' => $round->id, 'error_count' => 1, 'box' => 0, 'next_review_at' => '2026-12-21 00:00:00']);
    }

    private function answer(GameRound $round, int $optionIndex)
    {
        return $this->postJson('/api/review/answers', ['roundId' => (string) $round->id, 'optionId' => (string) $round->options[$optionIndex]->id]);
    }

    public function test_due_lists_oldest_then_most_missed_up_to_the_session_size(): void
    {
        Setting::put('review_session_size', 3);
        $level = $this->level();
        $this->due($this->round($level, 'حديث'));
        $this->due($this->round($level, 'أكثر خطأ'), ['error_count' => 5]);
        $this->due($this->round($level, 'الأقدم'), ['next_review_at' => '2026-12-10 00:00:00']);
        $this->due($this->round($level, 'متبق'));
        $this->due($this->round($level, 'غداً'), ['next_review_at' => '2026-12-22 00:00:00']);
        $this->due($this->round($level, 'متقن'), ['next_review_at' => null, 'box' => 4]);

        $response = $this->getJson('/api/review/due')->assertOk()->assertJsonPath('dueCount', 4);

        $this->assertSame(['الأقدم', 'أكثر خطأ', 'حديث'], $response->json('items.*.prompt'));
        $this->assertSame('مهارة', $response->json('items.0.skillTitle'));
        $this->assertSame('quiz', $response->json('items.0.levelType'));
    }

    public function test_due_never_reveals_the_answer(): void
    {
        $this->due($this->round());
        $order = $this->round($this->level('order_sequence'));
        $this->due($order);
        $correctOrder = $order->options->map(fn ($o) => (string) $o->id)->all();

        // Options are shuffled, so repeat enough times to notice a lucky order.
        for ($i = 0; $i < 20; $i++) {
            $items = $this->getJson('/api/review/due')->assertOk()->json('items');
            array_walk_recursive($items, fn ($v, $key) => $this->assertNotContains($key, ['isCorrect', 'correctOptionIds', 'feedback', 'trustImpact', 'orderIndex']));
            foreach ($items as $item) {
                $this->assertSame(['roundId', 'levelType', 'skillTitle', 'prompt', 'options'], array_keys($item));
                foreach ($item['options'] as $option) {
                    $this->assertSame(['id', 'text'], array_keys($option));
                }
            }
            $shown = collect($items)->firstWhere('levelType', 'order_sequence')['options'];
            $this->assertNotSame($correctOrder, array_column($shown, 'id'));
        }
    }

    public function test_unpublished_or_deleted_content_disappears(): void
    {
        $hide = [
            'level draft' => fn (Level $l) => $l->update(['status' => 'draft']),
            'skill draft' => fn (Level $l) => $l->skill->update(['status' => 'draft']),
            'section draft' => fn (Level $l) => $l->skill->section->update(['status' => 'draft']),
            'level deleted' => fn (Level $l) => $l->delete(),
            'section deleted' => fn (Level $l) => $l->skill->section->delete(),
        ];
        foreach ($hide as $case => $apply) {
            $round = $this->round();
            $this->due($round);
            $this->assertSame(1, $this->getJson('/api/review/due')->json('dueCount'), $case);

            $apply($round->level);

            $this->getJson('/api/review/due')->assertOk()->assertExactJson(['dueCount' => 0, 'items' => []]);
            $this->answer($round, 0)->assertNotFound();
        }
    }

    public function test_correct_answer_schedules_the_next_review(): void
    {
        $round = $this->round();
        $this->due($round);

        $this->answer($round, 0)->assertOk()->assertExactJson([
            'correct' => true,
            'correctOptionIds' => [(string) $round->options[0]->id],
            'feedback' => 'أحسنت',
            'nextReviewAt' => '2026-12-24T00:00:00+00:00',
        ]);
        $this->getJson('/api/review/due')->assertJsonPath('dueCount', 0);
    }

    public function test_wrong_answer_returns_tomorrow_with_the_right_option(): void
    {
        $round = $this->round();
        $this->due($round, ['box' => 2]);

        $this->answer($round, 1)->assertOk()
            ->assertJsonPath('correct', false)
            ->assertJsonPath('correctOptionIds', [(string) $round->options[0]->id])
            ->assertJsonPath('feedback', 'راجع الدرس')
            ->assertJsonPath('nextReviewAt', '2026-12-22T00:00:00+00:00');
    }

    public function test_order_question_is_graded_by_its_order(): void
    {
        $round = $this->round($this->level('order_sequence'));
        $this->due($round);
        $right = $round->options->map(fn ($o) => (string) $o->id)->all();

        $this->postJson('/api/review/answers', ['roundId' => (string) $round->id, 'orderedOptionIds' => array_reverse($right)])
            ->assertOk()->assertJsonPath('correct', false)->assertJsonPath('correctOptionIds', $right);
        Carbon::setTestNow('2026-12-22 09:00:00');
        $this->postJson('/api/review/answers', ['roundId' => (string) $round->id, 'orderedOptionIds' => $right])
            ->assertOk()->assertJsonPath('correct', true);
    }

    public function test_bad_answers_are_422_and_change_nothing(): void
    {
        $round = $this->round();
        $item = $this->due($round);
        $other = $this->round();
        $order = $this->round($this->level('order_sequence'));
        $this->due($order);
        $id = (string) $round->id;

        $this->postJson('/api/review/answers', [])->assertStatus(422)->assertJsonValidationErrors('roundId');
        $this->postJson('/api/review/answers', ['roundId' => $id])->assertStatus(422)->assertJsonValidationErrors('optionId');
        $this->postJson('/api/review/answers', ['roundId' => $id, 'optionId' => (string) $other->options[0]->id])
            ->assertStatus(422)->assertJsonValidationErrors('optionId');
        $this->postJson('/api/review/answers', ['roundId' => (string) $order->id, 'orderedOptionIds' => [(string) $order->options[0]->id]])
            ->assertStatus(422)->assertJsonValidationErrors('orderedOptionIds');

        $this->assertSame(1, $item->fresh()->error_count);
    }

    public function test_question_outside_the_users_list_is_404(): void
    {
        $mine = $this->round();
        $this->answer($mine, 0)->assertNotFound();

        $this->due($mine, ['user_id' => User::factory()->create()->id]);
        $this->answer($mine, 0)->assertNotFound();
        $this->getJson('/api/review/due')->assertJsonPath('dueCount', 0);
    }

    public function test_question_of_another_tenant_is_hidden(): void
    {
        $round = $this->round();
        $this->due($round);
        $tenant = Tenant::create(['name' => 'Other', 'code' => 'other', 'status' => 'active']);
        Section::query()->update(['tenant_id' => $tenant->id]);
        Skill::query()->update(['tenant_id' => $tenant->id]);
        Level::query()->update(['tenant_id' => $tenant->id]);

        $this->getJson('/api/review/due')->assertJsonPath('dueCount', 0);
        $this->answer($round, 0)->assertNotFound();
    }

    public function test_answer_keeps_the_streak_gives_no_xp_and_logs_an_event(): void
    {
        $this->user->forceFill(['total_xp' => 40, 'current_streak' => 3, 'last_activity_date' => '2026-12-20'])->save();
        $round = $this->round();
        $this->due($round);

        $this->answer($round, 0)->assertOk();

        $user = $this->user->fresh();
        $this->assertSame([4, 40], [(int) $user->current_streak, (int) $user->total_xp]);
        $event = AnalyticsEvent::where('event_name', 'review_answered')->sole();
        $this->assertSame((int) $round->level_id, (int) $event->level_id);
        $this->assertEquals(['roundId' => (string) $round->id, 'correct' => true], $event->payload);
    }

    public function test_switched_off_review_is_empty_and_rejects_answers(): void
    {
        $round = $this->round();
        $this->due($round);
        Setting::put('review_enabled', false);

        $this->getJson('/api/review/due')->assertOk()->assertExactJson(['dueCount' => 0, 'items' => []]);
        $this->answer($round, 0)->assertNotFound();
    }

    public function test_moving_tenant_or_deleting_the_account_clears_the_items(): void
    {
        $round = $this->round();
        $this->due($round);
        $tenant = Tenant::create(['name' => 'Other', 'code' => 'other', 'status' => 'active']);
        $super = User::factory()->create(['role' => 'super_admin']);
        $super->forceFill(['tenant_id' => null])->save();
        $this->actingAs($super, 'sanctum')->putJson("/api/super/users/{$this->user->id}", ['tenantId' => (string) $tenant->id])->assertOk();
        $this->assertSame(0, ReviewItem::count());

        $leaving = User::factory()->create(['role' => 'trainee', 'password' => 'secret123']);
        $this->due($round, ['user_id' => $leaving->id]);
        $this->actingAs($leaving, 'sanctum')->deleteJson('/api/account', ['password' => 'secret123'])->assertNoContent();
        $this->assertSame(0, ReviewItem::count());
    }
}
