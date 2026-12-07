<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TeamMessage extends Model
{
    protected $fillable = ['sender_id', 'recipient_id', 'body', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    /** Messages exchanged between two users, in either direction. */
    public function scopeBetween($query, int $a, int $b)
    {
        return $query->where(fn ($q) => $q->where('sender_id', $a)->where('recipient_id', $b))
            ->orWhere(fn ($q) => $q->where('sender_id', $b)->where('recipient_id', $a));
    }

    public function toApi(int $viewerId): array
    {
        return [
            'id' => (string) $this->id,
            'senderId' => (string) $this->sender_id,
            'body' => $this->body,
            'sentAt' => $this->created_at?->toIso8601String(),
            'readAt' => $this->read_at?->toIso8601String(),
            'mine' => $this->sender_id === $viewerId,
        ];
    }
}
