<?php

namespace App\Services;

use App\Models\GameRound;
use App\Models\Level;

class ScoringService
{
    /** Score 0..100 for a level given the submitted answers. */
    public function score(Level $level, array $answers): int
    {
        $rounds = $level->rounds()->with('options')->orderBy('order_index')->get();
        if ($rounds->isEmpty()) {
            return 0;
        }

        $byRound = collect($answers)->keyBy('roundId');

        if ($level->type === 'chat_battle') {
            $first = $rounds->first();
            $trust = $first->initial_trust;
            foreach ($rounds as $r) {
                $a = $byRound->get((string) $r->id);
                $opt = $a ? $r->options->firstWhere('id', (int) $a['optionId']) : null;
                if ($opt) {
                    $trust += $opt->trust_impact;
                }
            }

            return max(0, min(100, $trust));
        }

        $correct = $rounds->filter(fn (GameRound $r) => $this->roundCorrect($level->type, $r, $byRound->get((string) $r->id) ?? []))->count();

        return (int) round($correct / $rounds->count() * 100);
    }

    /** Whether one answer is right: the exact order for order_sequence, a correct option for quiz and match_pairs. */
    public function roundCorrect(string $levelType, GameRound $round, array $answer): bool
    {
        if ($levelType === 'order_sequence') {
            return ($answer['orderedOptionIds'] ?? []) === $round->options->sortBy('order_index')->pluck('id')->map(fn ($x) => (string) $x)->values()->all();
        }

        return (bool) $round->options->firstWhere('id', (int) ($answer['optionId'] ?? 0))?->is_correct;
    }

    public function passed(Level $level, int $score): bool
    {
        return $score >= $level->pass_threshold;
    }
}
