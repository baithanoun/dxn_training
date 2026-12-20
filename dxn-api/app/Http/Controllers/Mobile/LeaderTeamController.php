<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Section;
use App\Models\User;
use App\Models\UserLevelProgress;
use App\Services\ProgressService;
use Illuminate\Http\Request;

class LeaderTeamController extends Controller
{
    public function __invoke(Request $request, ProgressService $progress)
    {
        $leader = $request->user();
        if ($leader->role !== 'leader' && $leader->role !== 'admin') {
            return response()->json(['message' => 'لا تملك صلاحية لهذا الإجراء.'], 403);
        }

        $members = User::where('sponsor_id', $leader->id)->where('is_active', true)->get();
        $publishedSections = Section::where('status', 'published')
            ->orderBy('order_index')
            ->with(['skills' => fn ($q) => $q->where('status', 'published')->orderBy('order_index')
                ->with(['levels' => fn ($q2) => $q2->where('status', 'published')->orderBy('order_index')])])
            ->get();
        $totalPublished = $publishedSections->sum(
            fn (Section $section) => $section->skills->sum(fn ($skill) => $skill->levels->count())
        );

        $out = [];
        foreach ($members as $m) {
            $summary = $progress->memberSummary($m, $publishedSections);
            $completed = UserLevelProgress::where('user_id', $m->id)->where('status', 'completed')->count();
            $progressPercent = $totalPublished > 0 ? (int) round($completed / $totalPublished * 100) : 0;
            $lastActiveDays = $m->last_activity_date
                ? (int) $m->last_activity_date->copy()->startOfDay()->diffInDays(now()->startOfDay())
                : 999;
            $status = 'INACTIVE';
            if ($progressPercent === 100) {
                $status = 'COMPLETED';
            } elseif ($lastActiveDays <= 3) {
                $status = 'ACTIVE';
            }
            $out[] = [
                'id' => (string) $m->id,
                'name' => $m->name,
                'progressPercent' => $progressPercent,
                'lastActiveDays' => $lastActiveDays,
                'status' => $status,
                'badges' => $summary['badges'],
                'sections' => $summary['sections'],
            ];
        }

        return response()->json($out);
    }
}
