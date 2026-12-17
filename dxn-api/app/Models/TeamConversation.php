<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeamConversation extends Model
{
    /** The participants of a team conversation. */
    protected $fillable = [
        'participant_a_id',
        'participant_b_id',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function participantA(): BelongsTo
    {
        return $this->belongsTo(User::class, 'participant_a_id');
    }

    public function participantB(): BelongsTo
    {
        return $this->belongsTo(User::class, 'participant_b_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TeamMessage::class, 'conversation_id')->latest();
    }

    /**
     * The other participant relative to a given user.
     *
     * @param  int|string  $userId
     */
    public function otherParticipantId(mixed $userId): ?string
    {
        if ((string) $this->participant_a_id === (string) $userId) {
            return (string) $this->participant_b_id;
        }
        if ((string) $this->participant_b_id === (string) $userId) {
            return (string) $this->participant_a_id;
        }

        return null;
    }

    /**
     * Two users may converse while they are in the same team: leader-member (direct
     * sponsor link) or members of the same leader; never with an admin, never inactive.
     * Checked on every read/send so a member who moves team loses the old threads.
     */
    public static function allowed(User $actor, User $target): bool
    {
        if ($actor->id === $target->id) {
            return false;
        }
        if ($actor->role === 'admin' || $target->role === 'admin' || ! $target->is_active) {
            return false;
        }
        if ($actor->sponsor_id === $target->id || $target->sponsor_id === $actor->id) {
            return true;
        }

        return $actor->sponsor_id !== null && $actor->sponsor_id === $target->sponsor_id;
    }

    /** The user is a participant and the team link is still live. */
    public function isOpenFor(User $user): bool
    {
        $otherId = $this->otherParticipantId($user->id);
        $other = $otherId === null ? null : User::find($otherId);

        return $other !== null && self::allowed($user, $other);
    }
}
