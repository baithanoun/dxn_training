<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Level;
use App\Models\Section;
use App\Models\User;
use App\Models\UserLevelProgress;
use Illuminate\Support\Collection;

class ProgressService
{
    /** Published, non-trashed levels of a section in skill then level order. */
    public function orderedLevels(Section $section): Collection
    {
        return $section->skills()
            ->where('status', 'published')
            ->orderBy('order_index')
            ->with(['levels' => fn ($q) => $q->where('status', 'published')->orderBy('order_index')])
            ->get()
            ->flatMap(fn ($skill) => $skill->levels);
    }

    /** Use preloaded published skills/levels when available to avoid per-member queries. */
    private function summaryLevels(Section $section): Collection
    {
        if ($section->relationLoaded('skills')) {
            return $section->skills->flatMap(fn ($skill) => $skill->relationLoaded('levels') ? $skill->levels : collect());
        }

        return $this->orderedLevels($section);
    }

    /** Final level of a section: flagged is_final_quiz, else last in order. */
    public function finalLevel(Section $section): ?Level
    {
        $levels = $this->orderedLevels($section);
        $flagged = $levels->firstWhere('is_final_quiz', true);

        return $flagged ?? $levels->last();
    }

    /** Per-level status map for a user. */
    public function levelStatuses(User $user): array
    {
        $progress = UserLevelProgress::where('user_id', $user->id)->get()->keyBy('level_id');
        $result = [];
        foreach (Section::where('status', 'published')->orderBy('order_index')->get() as $section) {
            $levels = $this->orderedLevels($section);
            $sectionUnlocked = $this->sectionUnlocked($user, $section);
            $prevCompleted = true;
            foreach ($levels as $level) {
                if (! $sectionUnlocked) {
                    $result[$level->id] = 'LOCKED';

                    continue;
                }
                $row = $progress->get($level->id);
                if ($row && $row->status === 'completed') {
                    $result[$level->id] = 'COMPLETED';
                    $prevCompleted = true;
                } elseif ($row && $row->status === 'attempted') {
                    $result[$level->id] = 'UNLOCKED';
                    $prevCompleted = false;
                } else {
                    if ($prevCompleted) {
                        $result[$level->id] = 'UNLOCKED';
                        $prevCompleted = false;
                    } else {
                        $result[$level->id] = 'LOCKED';
                    }
                }
            }
        }

        return $result;
    }

    /** Per-section status map for a user. */
    public function sectionStatuses(User $user): array
    {
        // M-1: load level statuses and all certificates once for the whole section loop.
        $statuses = $this->levelStatuses($user);
        $certificates = Certificate::where('user_id', $user->id)
            ->get(['section_id', 'code', 'issued_at'])->keyBy('section_id');

        $result = [];
        foreach (Section::where('status', 'published')->orderBy('order_index')->get() as $section) {
            $cert = $certificates->get($section->id);
            if ($cert) {
                $result[$section->id] = [
                    'status' => 'COMPLETED',
                    'certificateIssued' => true,
                    'certificateId' => $cert->code,
                    'completedAt' => $cert->issued_at?->toDateString(),
                ];

                continue;
            }
            $requiredId = $section->required_section_id;
            if ($requiredId && ! $certificates->has($requiredId)) {
                $result[$section->id] = ['status' => 'LOCKED', 'certificateIssued' => false, 'certificateId' => null, 'completedAt' => null];

                continue;
            }
            $levels = $this->orderedLevels($section);
            $hasUnlocked = $levels->contains(fn ($l) => ($statuses[$l->id] ?? 'LOCKED') !== 'LOCKED');
            // M-2: without a certificate the section is never COMPLETED, even if every level is done.
            $result[$section->id] = [
                'status' => $hasUnlocked ? 'UNLOCKED' : 'LOCKED',
                'certificateIssued' => false,
                'certificateId' => null,
                'completedAt' => null,
            ];
        }

        return $result;
    }

    /**
     * D5 option (أ): badges are computed from current progress data; no badges table or manual award endpoint.
     * Rules: `first_section` = at least one certificate, `streak_7` = current streak >= 7 days,
     * `all_complete` = published content exists, every published level is completed, and every
     * published section has a certificate. `certificate` in a section summary means "issued".
     *
     * @return array{badges: list<string>, sections: list<array{title: string, completedLevels: int, totalLevels: int, certificate: bool}>}
     */
    public function memberSummary(User $user, ?Collection $publishedSections = null): array
    {
        $certificateSectionIds = Certificate::where('user_id', $user->id)->pluck('section_id')->flip();
        $completedLevelIds = UserLevelProgress::where('user_id', $user->id)
            ->where('status', 'completed')
            ->pluck('level_id')
            ->flip();

        $sections = $publishedSections ?? Section::where('status', 'published')->orderBy('order_index')->get();
        $sectionSummaries = [];
        $publishedLevelIds = collect();
        foreach ($sections as $section) {
            $levels = $this->summaryLevels($section);
            $publishedLevelIds = $publishedLevelIds->merge($levels->pluck('id'));
            $sectionSummaries[] = [
                'title' => $section->title,
                'completedLevels' => $levels->filter(fn (Level $level) => $completedLevelIds->has($level->id))->count(),
                'totalLevels' => $levels->count(),
                'certificate' => $certificateSectionIds->has($section->id),
            ];
        }

        $badges = [];
        if ($certificateSectionIds->isNotEmpty()) {
            $badges[] = 'first_section';
        }
        if ($user->current_streak >= 7) {
            $badges[] = 'streak_7';
        }
        if ($publishedLevelIds->isNotEmpty()
            && $publishedLevelIds->every(fn ($levelId) => $completedLevelIds->has($levelId))
            && $sections->every(fn (Section $section) => $certificateSectionIds->has($section->id))) {
            $badges[] = 'all_complete';
        }

        return ['badges' => $badges, 'sections' => $sectionSummaries];
    }

    public function isUnlocked(User $user, Level $level): bool
    {
        $statuses = $this->levelStatuses($user);

        return ($statuses[$level->id] ?? 'LOCKED') !== 'LOCKED';
    }

    public function completionPercent(User $user): int
    {
        $published = Level::where('status', 'published')->count();
        if ($published === 0) {
            return 0;
        }
        $completed = UserLevelProgress::where('user_id', $user->id)->where('status', 'completed')->count();

        return (int) round($completed / $published * 100);
    }

    /**
     * Published-section completion for the admin user detail.
     *
     * @return array<int, array{sectionId: string, sectionTitle: string, completedLevels: int, totalLevels: int, progressPercent: int}>
     */
    public function sectionProgress(User $user): array
    {
        $completed = UserLevelProgress::where('user_id', $user->id)
            ->where('status', 'completed')
            ->pluck('level_id')
            ->flip();

        $result = [];
        foreach (Section::where('status', 'published')->orderBy('order_index')->get() as $section) {
            $levels = $this->orderedLevels($section);
            $total = $levels->count();
            $done = $levels->filter(fn (Level $level) => $completed->has($level->id))->count();

            $result[] = [
                'sectionId' => (string) $section->id,
                'sectionTitle' => $section->title,
                'completedLevels' => $done,
                'totalLevels' => $total,
                'progressPercent' => $total === 0 ? 0 : (int) round($done / $total * 100),
            ];
        }

        return $result;
    }

    private function sectionUnlocked(User $user, Section $section): bool
    {
        if (! $section->required_section_id) {
            return true;
        }

        return Certificate::where('user_id', $user->id)->where('section_id', $section->required_section_id)->exists();
    }
}
