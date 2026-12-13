<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['leader_id', 'title', 'scheduled_at', 'meet_url', 'recording_url'])]
class TeamMeeting extends Model
{
    protected $casts = [
        'scheduled_at' => 'datetime',
    ];

    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_id');
    }

    /** upcoming | live (from 15 min before until 2 h after start) | ended */
    protected function status(): Attribute
    {
        return Attribute::get(function (): string {
            $now = now();
            if ($now->lt($this->scheduled_at->copy()->subMinutes(15))) {
                return 'upcoming';
            }

            return $now->lte($this->scheduled_at->copy()->addHours(2)) ? 'live' : 'ended';
        });
    }
}
