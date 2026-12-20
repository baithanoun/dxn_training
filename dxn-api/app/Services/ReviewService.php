<?php

namespace App\Services;

use App\Models\GameRound;
use App\Models\ReviewItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Spaced review: a missed question returns after 1, 3, 7 and 14 days, then counts as mastered. */
class ReviewService
{
    /** Days until the next review, by box. */
    public const INTERVALS = [1, 3, 7, 14];

    /** Level types whose questions have one right answer. */
    public const LEVEL_TYPES = ['quiz', 'match_pairs', 'order_sequence'];

    /** Returns null when the answer is right and the question was never missed. */
    public function record(User $user, GameRound $round, bool $correct): ?ReviewItem
    {
        return DB::transaction(function () use ($user, $round, $correct) {
            $key = ['user_id' => $user->id, 'round_id' => $round->id];

            // Insert first so two devices missing the same question at once still end with one row.
            if (! $correct && ReviewItem::insertOrIgnore($key + ['next_review_at' => $this->dueIn(0), 'created_at' => now(), 'updated_at' => now()])) {
                return ReviewItem::where($key)->firstOrFail();
            }

            $item = ReviewItem::where($key)->lockForUpdate()->first();
            if (! $correct) {
                $item?->update(['error_count' => $item->error_count + 1, 'box' => 0, 'next_review_at' => $this->dueIn(0)]);
            } elseif ($item?->next_review_at?->isPast()) {
                // Only a review that is due counts, so repeating an answer cannot skip a box.
                $box = $item->box + 1;
                $item->update(['box' => $box, 'next_review_at' => isset(self::INTERVALS[$box]) ? $this->dueIn($box) : null]);
            }

            return $item;
        });
    }

    /** Start of the day, so a late review does not push the next one past its morning. */
    private function dueIn(int $box): \DateTimeInterface
    {
        return now()->startOfDay()->addDays(self::INTERVALS[$box]);
    }
}
