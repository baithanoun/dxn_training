<?php

namespace App\Http\Requests\Admin;

use App\Models\Level;
use App\Models\RoundOption;
use Illuminate\Validation\Validator;

class RoundsRequest extends AdminRequest
{
    public function rules(): array
    {
        return [
            'rounds' => ['required', 'array', 'min:1'],
            'rounds.*.id' => ['nullable', 'string', 'distinct'],
            'rounds.*.title' => ['nullable', 'string', 'max:255'],
            'rounds.*.prompt' => ['required', 'string', 'max:2000'],
            'rounds.*.initialTrust' => ['required', 'integer', 'between:0,100'],
            'rounds.*.options' => ['required', 'array', 'min:2'],
            'rounds.*.options.*.id' => ['nullable', 'string', 'distinct'],
            'rounds.*.options.*.text' => ['required', 'string', 'max:1000'],
            'rounds.*.options.*.isCorrect' => ['required', 'boolean'],
            'rounds.*.options.*.isNeutral' => ['required', 'boolean'],
            'rounds.*.options.*.trustImpact' => ['required', 'integer', 'between:-100,100'],
            'rounds.*.options.*.feedback' => ['nullable', 'string', 'max:5000'],
            'rounds.*.options.*.xpBonus' => ['nullable', 'integer', 'between:0,100'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $level = Level::findOrFail($this->route('id'));
            $type = $level->type;
            if ($type === 'lesson') {
                $v->errors()->add('rounds', 'مستوى الدرس لا يحتوي على أسئلة.');

                return;
            }

            // Ids must belong to this level: a round to the level, an option to the round it is sent under.
            $roundIds = $level->rounds()->pluck('id')->map(fn ($id) => (string) $id)->all();
            $options = RoundOption::whereIn('round_id', $roundIds)
                ->get(['id', 'round_id'])
                ->keyBy(fn ($o) => (string) $o->id);
            foreach ($this->input('rounds', []) as $i => $r) {
                $roundId = isset($r['id']) ? (string) $r['id'] : null;
                if ($roundId !== null && ! in_array($roundId, $roundIds, true)) {
                    $v->errors()->add("rounds.$i.id", 'هذا السؤال لا يتبع هذا المستوى.');
                }
                foreach (is_array($r['options'] ?? null) ? $r['options'] : [] as $j => $o) {
                    $optionId = isset($o['id']) ? (string) $o['id'] : null;
                    if ($optionId === null) {
                        continue;
                    }
                    $option = $options->get($optionId);
                    if (! $option || $roundId === null || (string) $option->round_id !== $roundId) {
                        $v->errors()->add("rounds.$i.options.$j.id", 'هذا الخيار لا يتبع هذا السؤال.');
                    }
                }
            }

            foreach (self::answerErrors($type, $this->input('rounds', [])) as $key => $message) {
                $v->errors()->add($key, $message);
            }
        }];
    }

    /**
     * Rules about right answers, shared with the section import.
     *
     * @return array<string, string> error key => message
     */
    public static function answerErrors(string $type, array $rounds): array
    {
        if ($type === 'lesson') {
            return $rounds === [] ? [] : ['rounds' => 'مستوى الدرس لا يحتوي على أسئلة.'];
        }
        $errors = [];
        foreach ($rounds as $i => $r) {
            $options = is_array($r['options'] ?? null) ? $r['options'] : [];
            foreach ($options as $j => $o) {
                if (($o['isCorrect'] ?? false) === true && ($o['isNeutral'] ?? false) === true) {
                    $errors["rounds.$i.options.$j.isNeutral"] = 'لا يمكن أن يكون الخيار صحيحاً ومحايداً معاً.';
                }
            }
            if ($type !== 'order_sequence' && ! collect($options)->contains(fn ($o) => ($o['isCorrect'] ?? false) === true)) {
                $errors["rounds.$i.options"] = 'حدّد إجابة صحيحة واحدة على الأقل لكل سؤال.';
            }
        }

        return $errors;
    }
}
