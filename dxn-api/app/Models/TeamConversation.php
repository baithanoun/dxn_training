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
}
