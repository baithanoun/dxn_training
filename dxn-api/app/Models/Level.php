<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['skill_id', 'title', 'type', 'pass_threshold', 'xp_reward', 'order_index', 'is_final_quiz', 'status'])]
class Level extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const TYPES = ['lesson', 'quiz', 'chat_battle', 'match_pairs', 'order_sequence'];

    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    public function cards(): HasMany
    {
        return $this->hasMany(LessonCard::class)->orderBy('order_index');
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(GameRound::class)->orderBy('order_index');
    }

    /** A lesson needs a card and any other type a round; $type checks a type the level is about to get. */
    public function hasContent(?string $type = null): bool
    {
        return ($type ?? $this->type) === 'lesson' ? $this->cards()->exists() : $this->rounds()->exists();
    }

    protected function casts(): array
    {
        return [
            'is_final_quiz' => 'boolean',
        ];
    }
}
