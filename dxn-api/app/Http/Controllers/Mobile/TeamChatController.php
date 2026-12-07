<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\TeamMessage;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Private chat between a leader and the members they sponsor.
 * Access follows the live sponsor link only: admins have no access, and after a member
 * moves team, neither the old nor the new leader can read the earlier thread.
 */
class TeamChatController extends Controller
{
    public function conversations(Request $request)
    {
        $me = $request->user();
        $partners = collect();
        if ($me->role === 'leader') {
            $partners = User::where('sponsor_id', $me->id)->where('is_active', true)->orderBy('name')->get();
        }
        if ($me->sponsor_id && ($sponsor = User::where('id', $me->sponsor_id)->where('role', 'leader')->where('is_active', true)->first())) {
            $partners->prepend($sponsor);
        }

        return response()->json($partners->map(function (User $p) use ($me) {
            $last = TeamMessage::between($me->id, $p->id)->latest('id')->first();

            return [
                'userId' => (string) $p->id,
                'name' => $p->name,
                'isLeader' => $p->id === $me->sponsor_id,
                'unreadCount' => TeamMessage::where('sender_id', $p->id)->where('recipient_id', $me->id)->whereNull('read_at')->count(),
                'lastMessage' => $last?->toApi($me->id),
            ];
        })->values());
    }

    public function messages(Request $request, string $userId)
    {
        $me = $request->user();
        $partner = $this->partnerOrFail($me, $userId);
        $before = $request->integer('before');

        $page = TeamMessage::between($me->id, $partner->id)
            ->when($before > 0, fn ($q) => $q->where('id', '<', $before))
            ->orderByDesc('id')->limit(50)->get()->reverse()->values();

        return response()->json($page->map(fn (TeamMessage $m) => $m->toApi($me->id)));
    }

    public function send(Request $request, string $userId)
    {
        $me = $request->user();
        $partner = $this->partnerOrFail($me, $userId);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        $message = TeamMessage::create([
            'sender_id' => $me->id,
            'recipient_id' => $partner->id,
            'body' => $data['body'], // TrimStrings middleware already trimmed it.
        ]);

        return response()->json($message->toApi($me->id), 201);
    }

    public function markRead(Request $request, string $userId)
    {
        $me = $request->user();
        $partner = $this->partnerOrFail($me, $userId);
        TeamMessage::where('sender_id', $partner->id)->where('recipient_id', $me->id)
            ->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }

    private function partnerOrFail(User $me, string $userId): User
    {
        $partner = ctype_digit($userId) ? User::where('id', $userId)->where('is_active', true)->first() : null;
        $allowed = $partner && (
            ($me->role === 'leader' && $partner->sponsor_id === $me->id)
            || ($partner->role === 'leader' && $me->sponsor_id === $partner->id)
        );
        abort_unless($allowed, 403, 'Forbidden');

        return $partner;
    }
}
