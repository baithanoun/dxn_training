<?php

namespace App\Http\Requests\Admin;

use App\Models\Level;
use App\Models\Section;
use App\Models\Skill;
use App\Support\CurrentTenant;
use Illuminate\Validation\Rule;

class LevelRequest extends AdminRequest
{
    public function rules(): array
    {
        return [
            'skillId' => [$this->isMethod('POST') ? 'required' : 'prohibited', Rule::exists('skills', 'id')->whereNull('deleted_at')->where('tenant_id', app(CurrentTenant::class)->id())],
            'title' => [$this->req(), 'string', 'max:255'],
            'type' => [$this->req(), Rule::in(Level::TYPES)],
            'passThreshold' => ['sometimes', 'integer', 'between:0,100'],
            'xpReward' => ['sometimes', 'integer', 'between:0,1000'],
            'isFinalQuiz' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::in(Section::STATUSES)],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $levelId = $this->route('level');
            $level = $levelId ? Level::with(['skill.section'])->find($levelId) : null;

            $skillId = $this->input('skillId') ?? ($level?->skill_id);
            $status = $this->input('status') ?? ($level?->status);
            $type = $this->input('type') ?? ($level?->type);
            $isFinalQuiz = $this->input('isFinalQuiz') ?? ($level?->is_final_quiz);

            // P5: isFinalQuiz can only be true for quiz type levels.
            if ($isFinalQuiz && $type !== 'quiz') {
                $validator->errors()->add('isFinalQuiz', 'يمكن تحديد "اختبار نهائي" فقط لمستويات نوع "اختبار".');
            }

            // Note: uniqueness of final quiz per section is enforced by
            // LevelController::clearOtherFinals() which runs after validation.

            // P1: A published level must have content (cards for lesson, rounds for others).
            if ($status === 'published' && $skillId) {
                $skill = Skill::where('id', $skillId)->first();
                if ($skill) {
                    if ($type === 'lesson') {
                        $cardCount = $level ? $level->cards()->count() : 0;
                        if ($cardCount === 0) {
                            $validator->errors()->add('status', 'لا يمكن نشر درس بدون بطاقات تعليمية. أضف بطاقة واحدة على الأقل قبل النشر.');
                        }
                    } else {
                        $roundCount = $level ? $level->rounds()->count() : 0;
                        if ($roundCount === 0) {
                            $validator->errors()->add('status', 'لا يمكن نشر اختبار أو محاكي بدون جولات. أضف جولة واحدة على الأقل عبر منشئ السيناريوهات قبل النشر.');
                        }
                    }
                }
            }

            // P7: A published level must belong to a published section and skill.
            if ($status === 'published' && $skillId) {
                $skill = Skill::where('id', $skillId)->first();
                if ($skill && $skill->status !== 'published') {
                    $validator->errors()->add('status', 'لا يمكن نشر مستوى تحت مهارة مسودة. انشر المهارة أولاً.');
                }
                if ($skill && $skill->section && $skill->section->status !== 'published') {
                    $validator->errors()->add('status', 'لا يمكن نشر مستوى تحت قسم مسود. انشر القسم أولاً.');
                }
            }
        });
    }
}
