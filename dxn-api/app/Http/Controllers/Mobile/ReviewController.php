<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\AnalyticsEvent;
use App\Models\ReviewItem;
use App\Models\RoundOption;
use App\Models\Setting;
use App\Models\User;
use App\Services\ReviewService;
use App\Services\ScoringService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Daily review of missed questions. The right answer is sent only after the user answers. */
class ReviewController extends Controller
{
    public function due(Request $request)
    {
        if (! $this->enabled()) {
            return response()->json(['dueCount' => 0, 'items' => []]);
        }

        $due = $this->visibleItems($request->user())->where('next_review_at', '<=', now());
        $items = (clone $due)
            ->with(['round.options', 'round.level.skill'])
            ->orderBy('next_review_at')->orderByDesc('error_count')->orderBy('id')
            ->limit((int) Setting::get('review_session_size', Setting::DEFAULTS['review_session_size']))
            ->get();

        return response()->json([
            'dueCount' => $due->count(),
            'items' => $items->map(fn (ReviewItem $item) => [
                'roundId' => (string) $item->round_id,
                'levelType' => $item->round->level->type,
                'skillTitle' => $item->round->level->skill->title ?? '',
                'prompt' => $item->round->prompt ?? '',
                'options' => $this->shuffled($item->round->options, $item->round->level->type === 'order_sequence')
                    ->map(fn (RoundOption $o) => ['id' => (string) $o->id, 'text' => $o->text ?? ''])->all(),
            ])->all(),
        ]);
    }

    public function answer(Request $request, ReviewService $review, ScoringService $scoring)
    {
        $answer = $request->validate([
            'roundId' => 'required|string',
            'optionId' => 'nullable|string',
            'orderedOptionIds' => 'nullable|array',
            'orderedOptionIds.*' => 'string',
        ]);

        $user = $request->user();
        $item = $this->enabled() ? $this->visibleItems($user)->where('round_id', $answer['roundId'])->first() : null;
        abort_if($item === null, 404);

        $round = $item->round;
        $type = $round->level->type;
        $optionIds = $round->options->map(fn (RoundOption $o) => (string) $o->id)->all();
        if ($type === 'order_sequence') {
            $sent = $answer['orderedOptionIds'] ?? [];
            if (count($sent) !== count($optionIds) || array_diff($optionIds, $sent) !== []) {
                throw ValidationException::withMessages(['orderedOptionIds' => 'رتّب كل الخيارات أولاً.']);
            }
        } elseif (! in_array($answer['optionId'] ?? null, $optionIds, true)) {
            throw ValidationException::withMessages(['optionId' => 'اختر إجابة من خيارات السؤال.']);
        }

        $correct = $scoring->roundCorrect($type, $round, $answer);
        $item = DB::transaction(function () use ($user, $round, $correct, $review) {
            $item = $review->record($user, $round, $correct);
            $user->touchStreak();
            $user->save();
            AnalyticsEvent::create([
                'user_id' => $user->id,
                'event_name' => 'review_answered',
                'level_id' => $round->level_id,
                'payload' => ['roundId' => (string) $round->id, 'correct' => $correct],
                'created_at' => now(),
            ]);

            return $item;
        });

        return response()->json([
            'correct' => $correct,
            'correctOptionIds' => $type === 'order_sequence'
                ? $optionIds
                : $round->options->where('is_correct', true)->map(fn (RoundOption $o) => (string) $o->id)->values()->all(),
            'feedback' => $type === 'order_sequence' ? '' : ($round->options->firstWhere('id', (int) $answer['optionId'])->feedback ?? ''),
            'nextReviewAt' => $item?->next_review_at?->toIso8601String(),
        ]);
    }

    private function enabled(): bool
    {
        return (bool) Setting::get('review_enabled', Setting::DEFAULTS['review_enabled']);
    }

    /** The user's items whose question is still published; the models' tenant scope applies inside whereHas. */
    private function visibleItems(User $user): Builder
    {
        return ReviewItem::where('user_id', $user->id)->whereHas('round.level', fn (Builder $level) => $level
            ->where('status', 'published')
            ->whereHas('skill', fn (Builder $skill) => $skill
                ->where('status', 'published')
                ->whereHas('section', fn (Builder $section) => $section->where('status', 'published'))));
    }

    /** @return Collection<int, RoundOption> never in the stored order when that order is the answer */
    private function shuffled(Collection $options, bool $orderIsTheAnswer): Collection
    {
        $mixed = $options->shuffle()->values();
        if ($orderIsTheAnswer && $mixed->pluck('id')->all() === $options->pluck('id')->all()) {
            $mixed->push($mixed->shift());
        }

        return $mixed;
    }
}
