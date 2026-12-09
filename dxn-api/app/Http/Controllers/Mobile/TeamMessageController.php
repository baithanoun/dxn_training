<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\TeamConversation;
use App\Models\TeamMessage;
use Illuminate\Http\Request;

class TeamMessageController extends Controller
{
    /** List messages of a conversation the user participates in. */
    public function index(Request $request, TeamConversation $conversation)
    {
        $user = $request->user();

        if ($conversation->otherParticipantId($user->id) === null) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $messages = $conversation->messages()
            ->with('sender:id,name,role')
            ->latest('created_at')
            ->paginate(50);

        $out = $messages->getCollection()->map(fn (TeamMessage $m): array => [
            'id' => (string) $m->id,
            'senderId' => (string) $m->sender_id,
            'senderName' => $m->sender?->name,
            'senderRole' => $m->sender?->role,
            'body' => $m->body,
            'createdAt' => $m->created_at->toIso8601String(),
            'readAt' => $m->read_at?->toIso8601String(),
        ])->values()->all();

        return response()->json([
            'data' => $out,
            'meta' => [
                'currentPage' => $messages->currentPage(),
                'perPage' => $messages->perPage(),
                'total' => $messages->total(),
                'lastPage' => $messages->lastPage(),
            ],
        ]);
    }

    /** Send a message to a conversation the user participates in. */
    public function store(Request $request, TeamConversation $conversation)
    {
        $user = $request->user();

        if ($conversation->otherParticipantId($user->id) === null) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $data = $request->validate([
            'body' => 'required|string|max:4000',
        ]);

        $message = TeamMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $user->id,
            'body' => $data['body'],
        ]);

        // Touch the conversation so it sorts to the top of the list.
        $conversation->touch();

        return response()->json([
            'id' => (string) $message->id,
            'senderId' => (string) $message->sender_id,
            'senderName' => $user->name,
            'senderRole' => $user->role,
            'body' => $message->body,
            'createdAt' => $message->created_at->toIso8601String(),
            'readAt' => null,
        ], 201);
    }
}
