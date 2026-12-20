<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RoundsRequest;
use App\Http\Resources\Admin\LevelDetailResource;
use App\Models\Level;
use Illuminate\Support\Facades\DB;

class RoundsController extends Controller
{
    public function __invoke(RoundsRequest $request, string $id)
    {
        $l = Level::findOrFail($id);
        DB::transaction(function () use ($l, $request) {
            $rounds = $request->validated('rounds');
            // A client that sends no ids keeps the old replace-everything behaviour.
            $l->rounds()->whereNotIn('id', collect($rounds)->pluck('id')->filter()->all())->delete();
            foreach ($rounds as $i => $r) {
                $attributes = [
                    'title' => $r['title'] ?? null,
                    'prompt' => $r['prompt'],
                    'initial_trust' => $r['initialTrust'],
                    'order_index' => $i + 1,
                ];
                if (isset($r['id'])) {
                    $round = $l->rounds()->findOrFail($r['id']);
                    $round->update($attributes);
                } else {
                    $round = $l->rounds()->create($attributes);
                }
                $round->options()->whereNotIn('id', collect($r['options'])->pluck('id')->filter()->all())->delete();
                foreach ($r['options'] as $j => $o) {
                    $optionAttributes = [
                        'text' => $o['text'],
                        'is_correct' => $o['isCorrect'],
                        'is_neutral' => $o['isNeutral'],
                        'trust_impact' => $o['trustImpact'],
                        'feedback' => $o['feedback'] ?? null,
                        'xp_bonus' => $o['xpBonus'] ?? 0,
                        'order_index' => $j + 1,
                    ];
                    if (isset($o['id'])) {
                        $round->options()->findOrFail($o['id'])->update($optionAttributes);
                    } else {
                        $round->options()->create($optionAttributes);
                    }
                }
            }
        });

        return new LevelDetailResource($l->load(['cards', 'rounds.options'])->loadCount(['cards', 'rounds']));
    }
}
