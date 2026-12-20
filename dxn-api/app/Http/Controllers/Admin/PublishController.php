<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Section;
use App\Models\Skill;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Publishes a section or a skill together with everything under it that has content. */
class PublishController extends Controller
{
    public function section(string $id): JsonResponse
    {
        $section = Section::with('skills.levels')->findOrFail($id);

        return $this->publish($section, $section->skills, 'لا يوجد في الحقيبة أي مستوى فيه محتوى. أضف بطاقة أو سؤالاً أولاً.');
    }

    public function skill(string $id): JsonResponse
    {
        $skill = Skill::with('levels', 'section')->findOrFail($id);
        if ($skill->section?->status !== 'published') {
            return response()->json(['message' => 'انشر القسم أولاً، فالمهارة لا تظهر للمتدربين داخل قسم مسودة.'], 422);
        }

        return $this->publish($skill, collect([$skill]), 'لا يوجد في المهارة أي مستوى فيه محتوى. أضف بطاقة أو سؤالاً أولاً.');
    }

    /** @param  Collection<int, Skill>  $skills */
    private function publish(Section|Skill $target, Collection $skills, string $emptyMessage): JsonResponse
    {
        $result = DB::transaction(function () use ($target, $skills) {
            $published = 0;
            $skipped = [];
            $visible = false;

            foreach ($skills as $skill) {
                $skillVisible = false;
                foreach ($skill->levels as $level) {
                    if ($level->status !== 'published') {
                        if (! $level->hasContent()) {
                            $skipped[] = [
                                'levelId' => (string) $level->id,
                                'title' => $level->title,
                                'reason' => $level->type === 'lesson' ? 'بلا بطاقات' : 'بلا أسئلة',
                            ];

                            continue;
                        }
                        $level->update(['status' => 'published']);
                        $published++;
                    }
                    $skillVisible = true;
                }
                if ($skillVisible) {
                    $skill->update(['status' => 'published']);
                    $visible = true;
                }
            }

            if (! $visible) {
                return null;
            }
            $target->update(['status' => 'published']);

            return ['publishedLevels' => $published, 'skipped' => $skipped];
        });

        return $result === null
            ? response()->json(['message' => $emptyMessage], 422)
            : response()->json($result);
    }
}
