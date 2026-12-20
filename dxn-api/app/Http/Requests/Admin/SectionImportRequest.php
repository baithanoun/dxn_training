<?php

namespace App\Http\Requests\Admin;

use App\Models\Level;
use App\Services\ContentCopier;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** An exported section file, checked with the same rules as the editors. */
class SectionImportRequest extends AdminRequest
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    protected function prepareForValidation(): void
    {
        abort_if(strlen($this->getContent()) > self::MAX_BYTES, 413);
    }

    public function rules(): array
    {
        $level = 'section.skills.*.levels.*.';
        $rules = [
            'formatVersion' => ['required', Rule::in([ContentCopier::FORMAT_VERSION])],
            'section' => ['required', 'array'],
            'section.title' => ['required', 'string', 'max:255'],
            'section.description' => ['nullable', 'string', 'max:5000'],
            'section.bagId' => ['nullable', 'integer', 'between:1,99'],
            'section.certificateTitle' => ['nullable', 'string', 'max:255'],
            'section.skills' => ['present', 'array', 'max:50'],
            'section.skills.*.title' => ['required', 'string', 'max:255'],
            'section.skills.*.icon' => ['nullable', 'string', 'max:255'],
            'section.skills.*.levels' => ['present', 'array', 'max:50'],
            $level.'title' => ['required', 'string', 'max:255'],
            $level.'type' => ['required', Rule::in(Level::TYPES)],
            $level.'passThreshold' => ['sometimes', 'integer', 'between:0,100'],
            $level.'xpReward' => ['sometimes', 'integer', 'between:0,1000'],
            $level.'isFinalQuiz' => ['sometimes', 'boolean'],
        ];
        foreach ([(new CardsRequest)->rules(), (new RoundsRequest)->rules()] as $group) {
            foreach ($group as $key => $rule) {
                // Ids mean nothing outside the place they were exported from.
                if (! str_ends_with($key, '.id')) {
                    $rules[$level.$key] = $rule;
                }
            }
        }
        // Unfinished drafts can be exported too, so a level may have no content yet.
        $rules[$level.'cards'] = $rules[$level.'rounds'] = ['nullable', 'array', 'max:200'];
        $rules[$level.'cards.*.media.*.type'][0] = $rules[$level.'cards.*.media.*.url'][0] = 'required';

        return $rules;
    }

    public function messages(): array
    {
        return [
            'formatVersion.required' => 'هذا ليس ملف حقيبة مصدَّراً من النظام.',
            'formatVersion.in' => 'إصدار ملف الحقيبة غير مدعوم.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            foreach ($this->input('section.skills') as $i => $skill) {
                foreach ($skill['levels'] as $j => $level) {
                    foreach (RoundsRequest::answerErrors($level['type'], $level['rounds'] ?? []) as $key => $message) {
                        $v->errors()->add("section.skills.$i.levels.$j.$key", $level['title'].': '.$message);
                    }
                }
            }
        }];
    }
}
