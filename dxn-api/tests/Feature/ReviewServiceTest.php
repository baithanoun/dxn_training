<?php

namespace Tests\Feature;

use App\Models\GameRound;
use App\Models\Level;
use App\Models\ReviewItem;
use App\Models\Section;
use App\Models\Skill;
use App\Models\User;
use App\Services\ReviewService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private GameRound $round;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 18:30:00');
        $section = Section::create(['title' => 'S', 'order_index' => 1, 'status' => 'published']);
        $skill = Skill::create(['section_id' => $section->id, 'title' => 'K', 'order_index' => 1, 'status' => 'published']);
        $level = Level::create(['skill_id' => $skill->id, 'title' => 'L', 'type' => 'quiz', 'order_index' => 1, 'status' => 'published']);
        $this->round = $level->rounds()->create(['prompt' => 'P', 'initial_trust' => 50, 'order_index' => 1]);
        $this->user = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function answer(bool $correct): ?ReviewItem
    {
        return app(ReviewService::class)->record($this->user, $this->round, $correct);
    }

    private function assertItem(int $box, ?string $due, int $errors): void
    {
        $item = ReviewItem::sole();
        $this->assertSame([$box, $due, $errors], [$item->box, $item->next_review_at?->toDateTimeString(), $item->error_count]);
    }

    public function test_wrong_answer_creates_one_item_due_tomorrow(): void
    {
        $this->assertNotNull($this->answer(false));
        $this->assertItem(0, '2026-12-21 00:00:00', 1);

        $this->answer(false);
        $this->assertItem(0, '2026-12-21 00:00:00', 2);
    }

    public function test_correct_answers_on_time_go_1_3_7_14_then_mastered(): void
    {
        $this->answer(false);

        // Reviewed at a later hour than the first mistake on purpose: the hour must not shift the next date.
        Carbon::setTestNow('2026-12-21 23:00:00');
        $this->answer(true);
        $this->assertItem(1, '2026-12-24 00:00:00', 1);

        Carbon::setTestNow('2026-12-24 06:00:00');
        $this->answer(true);
        $this->assertItem(2, '2026-12-31 00:00:00', 1);

        Carbon::setTestNow('2026-12-31 06:00:00');
        $this->answer(true);
        $this->assertItem(3, '2027-01-14 00:00:00', 1);

        Carbon::setTestNow('2027-01-14 06:00:00');
        $this->answer(true);
        $this->assertItem(4, null, 1);
    }

    public function test_same_correct_answer_twice_advances_once(): void
    {
        $this->answer(false);
        Carbon::setTestNow('2026-12-21 09:00:00');
        $this->answer(true);
        $this->answer(true);

        $this->assertItem(1, '2026-12-24 00:00:00', 1);
    }

    public function test_correct_answer_before_the_due_date_changes_nothing(): void
    {
        $this->answer(false);
        $this->answer(true);

        $this->assertItem(0, '2026-12-21 00:00:00', 1);
    }

    public function test_wrong_answer_on_mastered_item_restarts_it(): void
    {
        ReviewItem::create(['user_id' => $this->user->id, 'round_id' => $this->round->id, 'error_count' => 1, 'box' => 4, 'next_review_at' => null]);

        $this->answer(true);
        $this->assertItem(4, null, 1);

        $this->answer(false);
        $this->assertItem(0, '2026-12-21 00:00:00', 2);
    }

    public function test_correct_answer_without_item_records_nothing(): void
    {
        $this->assertNull($this->answer(true));
        $this->assertSame(0, ReviewItem::count());
    }

    public function test_deleting_the_question_deletes_its_items(): void
    {
        $this->answer(false);
        $this->round->delete();

        $this->assertSame(0, ReviewItem::count());
    }
}
