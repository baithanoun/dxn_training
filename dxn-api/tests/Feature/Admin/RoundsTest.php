<?php

namespace Tests\Feature\Admin;

use App\Models\Level;
use App\Models\Section;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoundsTest extends TestCase
{
    use RefreshDatabase;

    private function level(string $type = 'quiz'): Level
    {
        $s = Section::create(['title' => 'S', 'order_index' => 1, 'status' => 'draft']);
        $k = Skill::create(['section_id' => $s->id, 'title' => 'K', 'order_index' => 1, 'status' => 'draft']);

        return Level::create(['skill_id' => $k->id, 'title' => 'L', 'type' => $type, 'order_index' => 1, 'status' => 'draft']);
    }

    private function putRounds(Level $l, array $rounds)
    {
        return $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum')
            ->putJson("/api/admin/levels/{$l->id}/rounds", ['rounds' => $rounds]);
    }

    private function round(?array $opts = null, array $a = []): array
    {
        return $a + ['prompt' => 'P', 'initialTrust' => 50, 'options' => $opts ?? [
            ['text' => 'A', 'isCorrect' => true, 'isNeutral' => false, 'trustImpact' => 10],
            ['text' => 'B', 'isCorrect' => false, 'isNeutral' => false, 'trustImpact' => -10, 'feedback' => 'no', 'xpBonus' => 5],
        ]];
    }

    public function test_put_rounds_replaces_and_orders(): void
    {
        $l = $this->level();
        $l->rounds()->create(['prompt' => 'old', 'initial_trust' => 1, 'order_index' => 1]);

        $this->putRounds($l, [$this->round(null, ['title' => 'R1']), $this->round(null, ['prompt' => 'Second'])])
            ->assertOk()
            ->assertJsonCount(2, 'rounds')
            ->assertJsonPath('rounds.0.title', 'R1')
            ->assertJsonPath('rounds.0.orderIndex', 1)
            ->assertJsonPath('rounds.1.prompt', 'Second')
            ->assertJsonPath('rounds.1.orderIndex', 2)
            ->assertJsonPath('rounds.0.options.1.text', 'B')
            ->assertJsonPath('rounds.0.options.1.orderIndex', 2)
            ->assertJsonPath('rounds.0.options.1.xpBonus', 5);
        $this->assertSame(2, $l->rounds()->count());
    }

    public function test_round_without_correct_option_returns_422(): void
    {
        $this->putRounds($this->level(), [$this->round([
            ['text' => 'A', 'isCorrect' => false, 'isNeutral' => false, 'trustImpact' => 0],
            ['text' => 'B', 'isCorrect' => false, 'isNeutral' => true, 'trustImpact' => 0],
        ])])->assertStatus(422)->assertJsonValidationErrors('rounds.0.options');
    }

    public function test_empty_option_text_returns_422(): void
    {
        $this->putRounds($this->level(), [$this->round([
            ['text' => 'A', 'isCorrect' => true, 'isNeutral' => false, 'trustImpact' => 0],
            ['text' => '', 'isCorrect' => false, 'isNeutral' => false, 'trustImpact' => 0],
        ])])->assertStatus(422)->assertJsonValidationErrors('rounds.0.options.1.text');
    }

    public function test_failed_save_keeps_previous_rounds(): void
    {
        $l = $this->level();
        $this->putRounds($l, [$this->round(), $this->round()])->assertOk();
        $this->putRounds($l, [$this->round(null, ['initialTrust' => 500])])->assertStatus(422);
        $this->assertSame(2, $l->rounds()->count());
    }

    public function test_lesson_level_rejects_rounds(): void
    {
        $this->putRounds($this->level('lesson'), [$this->round()])->assertStatus(422);
    }

    public function test_correct_and_neutral_together_returns_422(): void
    {
        $this->putRounds($this->level(), [$this->round([
            ['text' => 'A', 'isCorrect' => true, 'isNeutral' => true, 'trustImpact' => 0],
            ['text' => 'B', 'isCorrect' => false, 'isNeutral' => false, 'trustImpact' => 0],
        ])])->assertStatus(422)->assertJsonValidationErrors('rounds.0.options.0.isNeutral');
    }

    public function test_saving_with_ids_keeps_round_and_option_ids(): void
    {
        $l = $this->level();
        $saved = $this->putRounds($l, [$this->round()])->assertOk()->json('rounds.0');

        $this->putRounds($l, [$this->round([
            ['id' => $saved['options'][0]['id'], 'text' => 'A changed', 'isCorrect' => true, 'isNeutral' => false, 'trustImpact' => 10],
            ['id' => $saved['options'][1]['id'], 'text' => 'B', 'isCorrect' => false, 'isNeutral' => false, 'trustImpact' => -10],
        ], ['id' => $saved['id'], 'prompt' => 'P changed'])])
            ->assertOk()
            ->assertJsonPath('rounds.0.id', $saved['id'])
            ->assertJsonPath('rounds.0.prompt', 'P changed')
            ->assertJsonPath('rounds.0.options.0.id', $saved['options'][0]['id'])
            ->assertJsonPath('rounds.0.options.0.text', 'A changed');

        $this->assertDatabaseHas('game_rounds', ['id' => $saved['id'], 'prompt' => 'P changed']);
        $this->assertDatabaseHas('round_options', ['id' => $saved['options'][0]['id'], 'text' => 'A changed']);
        $this->assertSame(1, $l->rounds()->count());
    }

    public function test_omitted_round_is_deleted_and_new_one_created(): void
    {
        $l = $this->level();
        [$keep, $drop] = $this->putRounds($l, [$this->round(), $this->round(null, ['prompt' => 'Old second'])])
            ->assertOk()
            ->json('rounds');

        $res = $this->putRounds($l, [
            $this->round(null, ['id' => $keep['id'], 'prompt' => 'Kept']),
            $this->round(null, ['prompt' => 'Brand new']),
        ])->assertOk()->assertJsonCount(2, 'rounds');

        $res->assertJsonPath('rounds.0.id', $keep['id'])
            ->assertJsonPath('rounds.0.prompt', 'Kept')
            ->assertJsonPath('rounds.1.prompt', 'Brand new');
        $this->assertNotSame($drop['id'], $res->json('rounds.1.id'));
        $this->assertDatabaseMissing('game_rounds', ['id' => $drop['id']]);
        $this->assertSame(2, $l->rounds()->count());
    }

    public function test_round_id_of_another_level_is_rejected(): void
    {
        $mine = $this->level();
        $other = $this->level();
        $foreign = $this->putRounds($other, [$this->round(null, ['prompt' => 'Other'])])->assertOk()->json('rounds.0');

        $this->putRounds($mine, [$this->round(null, ['id' => $foreign['id']])])
            ->assertStatus(422)
            ->assertJsonValidationErrors('rounds.0.id');

        $this->assertDatabaseHas('game_rounds', ['id' => $foreign['id'], 'prompt' => 'Other', 'level_id' => $other->id]);
        $this->assertSame(1, $other->rounds()->count());
        $this->assertSame(0, $mine->rounds()->count());
    }

    public function test_option_id_of_another_round_is_rejected(): void
    {
        $l = $this->level();
        [$first, $second] = $this->putRounds($l, [$this->round(), $this->round(null, ['prompt' => 'Second'])])
            ->assertOk()
            ->json('rounds');
        $foreignOption = $second['options'][0]['id'];

        $this->putRounds($l, [
            $this->round([
                ['id' => $foreignOption, 'text' => 'A', 'isCorrect' => true, 'isNeutral' => false, 'trustImpact' => 0],
                ['text' => 'B', 'isCorrect' => false, 'isNeutral' => false, 'trustImpact' => 0],
            ], ['id' => $first['id']]),
            $this->round(null, ['id' => $second['id'], 'prompt' => 'Second']),
        ])->assertStatus(422)->assertJsonValidationErrors('rounds.0.options.0.id');

        $this->assertDatabaseHas('round_options', ['id' => $foreignOption, 'round_id' => $second['id']]);
    }

    public function test_duplicate_round_id_is_rejected(): void
    {
        $l = $this->level();
        $saved = $this->putRounds($l, [$this->round()])->assertOk()->json('rounds.0');

        $this->putRounds($l, [
            $this->round(null, ['id' => $saved['id']]),
            $this->round(null, ['id' => $saved['id']]),
        ])->assertStatus(422)->assertJsonValidationErrors('rounds.1.id');

        $this->assertSame(1, $l->rounds()->count());
    }

    public function test_payload_without_ids_still_replaces_everything(): void
    {
        $l = $this->level();
        $old = $this->putRounds($l, [$this->round(), $this->round()])->assertOk()->json('rounds');

        $this->putRounds($l, [
            $this->round(null, ['prompt' => 'One']),
            $this->round(null, ['prompt' => 'Two']),
            $this->round(null, ['prompt' => 'Three']),
        ])
            ->assertOk()
            ->assertJsonCount(3, 'rounds')
            ->assertJsonPath('rounds.0.prompt', 'One')
            ->assertJsonPath('rounds.2.prompt', 'Three');

        $this->assertSame(3, $l->rounds()->count());
        foreach ($old as $round) {
            $this->assertDatabaseMissing('game_rounds', ['id' => $round['id']]);
        }
        $this->assertDatabaseMissing('round_options', ['id' => $old[0]['options'][0]['id']]);
    }

    public function test_reordering_options_by_id_updates_order_index(): void
    {
        $l = $this->level();
        $saved = $this->putRounds($l, [$this->round()])->assertOk()->json('rounds.0');
        [$a, $b] = [$saved['options'][0], $saved['options'][1]];

        $this->putRounds($l, [$this->round([
            ['id' => $b['id'], 'text' => $b['text'], 'isCorrect' => false, 'isNeutral' => false, 'trustImpact' => -10],
            ['id' => $a['id'], 'text' => $a['text'], 'isCorrect' => true, 'isNeutral' => false, 'trustImpact' => 10],
        ], ['id' => $saved['id']])])
            ->assertOk()
            ->assertJsonPath('rounds.0.options.0.id', $b['id'])
            ->assertJsonPath('rounds.0.options.0.orderIndex', 1)
            ->assertJsonPath('rounds.0.options.1.id', $a['id'])
            ->assertJsonPath('rounds.0.options.1.orderIndex', 2);

        $this->assertDatabaseHas('round_options', ['id' => $b['id'], 'order_index' => 1]);
        $this->assertDatabaseHas('round_options', ['id' => $a['id'], 'order_index' => 2]);
    }
}
