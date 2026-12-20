<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Section;
use Illuminate\Support\Facades\DB;

/** Publishes everything in a section that has content: its levels, their skills and the section itself. */
class PublishSectionController extends Controller
{
    public function __invoke(string $id)
    {
        $section = Section::with('skills.levels')->findOrFail($id);

        $result = DB::transaction(function () use ($section) {
            $published = 0;
            $skipped = [];
            $visible = false;

            foreach ($section->skills as $skill) {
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
            $section->update(['status' => 'published']);

            return ['publishedLevels' => $published, 'skipped' => $skipped];
        });

        if ($result === null) {
            return response()->json(['message' => 'لا يوجد في الحقيبة أي مستوى فيه محتوى. أضف بطاقة أو سؤالاً أولاً.'], 422);
        }

        return response()->json($result);
    }
}
