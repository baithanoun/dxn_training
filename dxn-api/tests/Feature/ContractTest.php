<?php

namespace Tests\Feature;

use App\Models\Level;
use App\Models\ReviewItem;
use App\Models\Section;
use App\Models\Skill;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The JSON files in /contracts are shared with the Android app's ContractTest.kt: the server must
 * answer and accept exactly what the app reads and sends.
 */
class ContractTest extends TestCase
{
    use RefreshDatabase;

    private function contract(string $name): array
    {
        return json_decode(file_get_contents(base_path("../contracts/$name.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Ids differ between runs, so only their type is compared. */
    private function withoutIds(mixed $value, string|int $key = ''): mixed
    {
        if (is_array($value)) {
            return collect($value)->map(fn ($v, $k) => $this->withoutIds($v, $k))->all();
        }

        return in_array($key, ['id', 'roundId'], true) ? get_debug_type($value) : $value;
    }

    /** A published section with one level of every type. */
    private function content(): Section
    {
        $section = Section::create(['title' => 'حقيبة العقد', 'order_index' => 1, 'status' => 'published']);
        $skill = Skill::create(['section_id' => $section->id, 'title' => 'مهارة', 'order_index' => 1, 'status' => 'published']);
        foreach (Level::TYPES as $i => $type) {
            $level = Level::create(['skill_id' => $skill->id, 'title' => $type, 'type' => $type, 'pass_threshold' => $type === 'lesson' ? 0 : 70, 'xp_reward' => 10, 'order_index' => $i + 1, 'status' => 'published']);
            if ($type === 'lesson') {
                $card = $level->cards()->create(['title' => 'بطاقة', 'body' => 'نص', 'order_index' => 1]);
                $card->media()->create(['type' => 'image', 'url' => 'https://example.com/a.png', 'order_index' => 0]);

                continue;
            }
            $round = $level->rounds()->create(['prompt' => 'سؤال', 'initial_trust' => 50, 'order_index' => 1]);
            $round->options()->create(['text' => 'أ', 'is_correct' => true, 'is_neutral' => false, 'trust_impact' => 20, 'feedback' => 'أحسنت', 'xp_bonus' => 0, 'order_index' => 1]);
            $round->options()->create(['text' => 'ب', 'is_correct' => false, 'is_neutral' => false, 'trust_impact' => -20, 'order_index' => 2]);
        }

        return $section;
    }

    private function actingAsRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create(['role' => $role] + $attributes);
        $this->actingAs($user, 'sanctum');

        return $user;
    }

    public function test_sections_tree_matches_the_contract(): void
    {
        $this->content();
        $this->actingAsRole('trainee');

        $actual = $this->getJson('/api/sections/tree')->assertOk()->json();

        $this->assertSame($this->withoutIds($this->contract('sections-tree')), $this->withoutIds($actual));
    }

    public function test_level_completion_request_is_accepted(): void
    {
        $levels = $this->content()->skills->first()->levels->keyBy('type');
        $this->actingAsRole('trainee');
        $this->postJson("/api/levels/{$levels['lesson']->id}/complete", ['answers' => []])->assertOk();

        $body = $this->contract('level-complete.request');
        $round = $levels['quiz']->rounds->first();
        $body['answers'][0]['roundId'] = (string) $round->id;
        $body['answers'][0]['optionId'] = (string) $round->options->first()->id;
        $this->postJson("/api/levels/{$levels['quiz']->id}/complete", $body)->assertOk()->assertJsonPath('passed', true);

        foreach (['chat_battle', 'match_pairs'] as $type) {
            $round = $levels[$type]->rounds->first();
            $this->postJson("/api/levels/{$levels[$type]->id}/complete", ['answers' => [
                ['roundId' => (string) $round->id, 'optionId' => (string) $round->options->first()->id],
            ]])->assertOk()->assertJsonPath('passed', true);
        }

        $body = $this->contract('level-complete-order.request');
        $round = $levels['order_sequence']->rounds->first();
        $body['answers'][0]['roundId'] = (string) $round->id;
        $body['answers'][0]['orderedOptionIds'] = $round->options->map(fn ($o) => (string) $o->id)->all();
        $this->postJson("/api/levels/{$levels['order_sequence']->id}/complete", $body)->assertOk()->assertJsonPath('passed', true);
    }

    public function test_meeting_request_is_accepted(): void
    {
        $this->actingAsRole('leader');

        $this->postJson('/api/team/meetings', $this->contract('meeting-create.request'))->assertCreated();
    }

    public function test_conversation_request_is_accepted(): void
    {
        $leader = User::factory()->create(['role' => 'leader']);
        $this->actingAsRole('trainee', ['sponsor_id' => $leader->id]);

        $body = $this->contract('conversation-start.request');
        $body['participantId'] = (string) $leader->id;
        $this->assertContains($this->postJson('/api/team/conversations', $body)->status(), [200, 201]);
    }

    public function test_review_matches_the_contract(): void
    {
        Carbon::setTestNow('2026-12-21 09:00:00');
        $levels = $this->content()->skills->first()->levels->keyBy('type');
        $user = $this->actingAsRole('trainee');
        $due = fn (string $type) => ReviewItem::create([
            'user_id' => $user->id, 'round_id' => $levels[$type]->rounds->first()->id, 'next_review_at' => now()->startOfDay(),
        ])->round;

        $round = $due('quiz');
        $actual = $this->getJson('/api/review/due')->assertOk()->json();
        usort($actual['items'][0]['options'], fn ($a, $b) => (int) $a['id'] <=> (int) $b['id']);
        $this->assertSame($this->withoutIds($this->contract('review-due')), $this->withoutIds($actual));

        $body = $this->contract('review-answer.request');
        $body['roundId'] = (string) $round->id;
        $body['optionId'] = (string) $round->options->first()->id;
        $expected = $this->contract('review-answer');
        $expected['correctOptionIds'] = [$body['optionId']];
        $this->assertSame($expected, $this->postJson('/api/review/answers', $body)->assertOk()->json());

        $round = $due('order_sequence');
        $body = $this->contract('review-answer-order.request');
        $body['roundId'] = (string) $round->id;
        $body['orderedOptionIds'] = $round->options->map(fn ($o) => (string) $o->id)->all();
        $this->postJson('/api/review/answers', $body)->assertOk()->assertJsonPath('correct', true);
        Carbon::setTestNow();
    }
}
