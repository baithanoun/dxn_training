<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A question a user answered wrong and will see again until it is mastered. */
#[Fillable(['user_id', 'round_id', 'error_count', 'box', 'next_review_at'])]
class ReviewItem extends Model
{
    public function round(): BelongsTo
    {
        return $this->belongsTo(GameRound::class, 'round_id');
    }

    protected function casts(): array
    {
        return [
            'error_count' => 'integer',
            'box' => 'integer',
            'next_review_at' => 'datetime',
        ];
    }
}
