<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\TeamConversation;
use App\Models\User;
use Illuminate\Http\Request;

class TeamConversationController extends Controller
{
    /** List the current user's team conversations with the latest message. */
    public function index(Request $request)
    {
        $user = $request->user();
        $this->ensureTeamThreads($user);

        $conversations = TeamConversation::where(function ($q) use ($user) {
            $q->where('participant_a_id', $user->id)
                ->orWhere('participant_b_id', $user->id);
        })
            ->with(['messages' => fn ($q) => $q->latest()->limit(1)])
            ->latest('updated_at')
            ->get();

        $out = [];
        foreach ($conversations as $c) {
            $otherId = $c->otherParticipantId($user->id);
            $other = User::find($otherId);
            $last = $c->messages->first();

            $out[] = [
                'id' => (string) $c->id,
                'participantId' => $otherId !== null ? (string) $otherId : null,
                'participantName' => $other?->name,
                'participantRole' => $other?->role,
                'lastMessage' => $last?->body,
                'lastMessageAt' => $last?->created_at?->toIso8601String(),
                // Count over all messages: the eager-loaded relation holds only the latest one.
                'unreadCount' => $c->messages()
                    ->where('sender_id', '!=', $user->id)
                    ->whereNull('read_at')
                    ->count(),
            ];
        }

        return response()->json($out);
    }

    /** Start (or return the existing) conversation with another team member. */
    public function store(Request $request)
    {
        $user = $request->user();
        // The app sends camelCase (project convention).
        if ($request->has('participantId') && ! $request->has('participant_id')) {
            $request->merge(['participant_id' => $request->input('participantId')]);
        }
        $data = $request->validate([
            'participant_id' => 'required|exists:users,id',
        ]);

        $participant = User::find($data['participant_id']);

        if (! $this->canConverse($user, $participant)) {
            return response()->json([
                'message' => 'You cannot start a conversation with this user.',
            ], 403);
        }

        // Normalize order so the same pair always maps to one conversation.
        [$a, $b] = $user->id < $participant->id
            ? [$user->id, $participant->id]
            : [$participant->id, $user->id];

        $conversation = TeamConversation::firstOrCreate(
            ['participant_a_id' => $a, 'participant_b_id' => $b],
            ['participant_a_id' => $a, 'participant_b_id' => $b]
        );

        return response()->json([
            'id' => (string) $conversation->id,
            'participantId' => (string) $participant->id,
            'participantName' => $participant->name,
            'participantRole' => $participant->role,
        ], $conversation->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Two users may converse when they are in the same team:
     * leader-member (direct sponsor link), member-member (same sponsor),
     * never with an admin.
     */
    private function canConverse(User $actor, User $target): bool
    {
        if ($actor->id === $target->id) {
            return false;
        }
        // Admins have no access to team conversations (owner decision).
        if ($actor->role === 'admin' || $target->role === 'admin' || ! $target->is_active) {
            return false;
        }
        if ($actor->sponsor_id === $target->id || $target->sponsor_id === $actor->id) {
            return true;
        }
        if ($actor->sponsor_id !== null && $actor->sponsor_id === $target->sponsor_id) {
            return true;
        }

        return false;
    }

    /** Mark the partner's messages in a conversation as read. */
    public function markRead(Request $request, TeamConversation $conversation)
    {
        $user = $request->user();
        if ($conversation->otherParticipantId($user->id) === null) {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        $conversation->messages()
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->noContent();
    }

    /** Ensure a thread with the user's leader and each direct member, so the list shows them before any message. */
    private function ensureTeamThreads(User $user): void
    {
        $partnerIds = User::where('sponsor_id', $user->id)->where('is_active', true)->pluck('id')->all();
        if ($user->sponsor_id !== null && User::whereKey($user->sponsor_id)->where('is_active', true)->exists()) {
            $partnerIds[] = $user->sponsor_id;
        }
        foreach ($partnerIds as $partnerId) {
            [$a, $b] = $user->id < $partnerId ? [$user->id, $partnerId] : [$partnerId, $user->id];
            TeamConversation::firstOrCreate(['participant_a_id' => $a, 'participant_b_id' => $b]);
        }
    }
}
