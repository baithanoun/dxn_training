<?php

namespace App\Services;

use App\Models\LessonCard;
use App\Models\Level;
use App\Models\Section;
use App\Models\Skill;
use Illuminate\Support\Facades\DB;

/** Copies training content: inside a tenant (duplicate) or through a file (export, import, templates). */
class ContentCopier
{
    public const FORMAT_VERSION = 1;

    public function __construct(private MediaService $media) {}

    /** Copy a level with its cards and questions as a draft at the end of a skill, or right after the original. */
    public function duplicateLevel(Level $src, ?Skill $into = null): Level
    {
        $src->loadMissing(['cards.media', 'rounds.options']);

        return DB::transaction(function () use ($src, $into) {
            $copy = $src->replicate(['cards_count', 'rounds_count']);
            $copy->status = 'draft';
            $copy->is_final_quiz = false;
            if ($into !== null) {
                $copy->skill_id = $into->id;
            } else {
                Level::where('skill_id', $src->skill_id)->where('order_index', '>', $src->order_index)->increment('order_index');
                $copy->title = $src->title.' (نسخة)';
                $copy->order_index = $src->order_index + 1;
            }
            $copy->save();
            foreach ($src->cards as $card) {
                $newCard = $copy->cards()->create($card->only(['title', 'body', 'tip', 'media_url', 'order_index']));
                foreach ($card->media as $m) {
                    $newCard->media()->create($m->only(['type', 'url', 'order_index']));
                }
            }
            foreach ($src->rounds as $round) {
                $newRound = $copy->rounds()->create($round->only(['title', 'prompt', 'initial_trust', 'order_index']));
                foreach ($round->options as $o) {
                    $newRound->options()->create($o->only(['text', 'is_correct', 'is_neutral', 'trust_impact', 'feedback', 'xp_bonus', 'order_index']));
                }
            }

            return $copy;
        });
    }

    /** Copy a skill with all its levels as a draft right after it. */
    public function duplicateSkill(Skill $src): Skill
    {
        $src->load(['levels.cards.media', 'levels.rounds.options']);

        return DB::transaction(function () use ($src) {
            Skill::where('section_id', $src->section_id)->where('order_index', '>', $src->order_index)->increment('order_index');
            $copy = $src->replicate();
            $copy->title = $src->title.' (نسخة)';
            $copy->status = 'draft';
            $copy->order_index = $src->order_index + 1;
            $copy->save();
            foreach ($src->levels as $level) {
                $this->duplicateLevel($level, $copy);
            }

            return $copy;
        });
    }

    /** A section as a file: content only, without ids, statuses or anything about users. */
    public function export(Section $section): array
    {
        $section->load(['skills.levels.cards.media', 'skills.levels.rounds.options']);

        return [
            'formatVersion' => self::FORMAT_VERSION,
            'section' => [
                'title' => $section->title,
                'description' => $section->description,
                'bagId' => $section->bag_id,
                'certificateTitle' => $section->certificate_title,
                'skills' => $section->skills->map(fn (Skill $skill) => [
                    'title' => $skill->title,
                    'icon' => $skill->icon,
                    'levels' => $skill->levels->map(fn (Level $level) => [
                        'title' => $level->title,
                        'type' => $level->type,
                        'passThreshold' => $level->pass_threshold,
                        'xpReward' => $level->xp_reward,
                        'isFinalQuiz' => $level->is_final_quiz,
                        'cards' => $level->cards->map(fn (LessonCard $card) => [
                            'title' => $card->title,
                            'body' => $card->body,
                            'tip' => $card->tip,
                            'media' => array_map(fn (array $m) => ['type' => $m['type'], 'url' => $m['url']], MediaService::mediaList($card)),
                        ])->all(),
                        'rounds' => $level->rounds->map(fn ($round) => [
                            'title' => $round->title,
                            'prompt' => $round->prompt,
                            'initialTrust' => $round->initial_trust,
                            'options' => $round->options->map(fn ($o) => [
                                'text' => $o->text,
                                'isCorrect' => $o->is_correct,
                                'isNeutral' => $o->is_neutral,
                                'trustImpact' => $o->trust_impact,
                                'feedback' => $o->feedback,
                                'xpBonus' => $o->xp_bonus,
                            ])->all(),
                        ])->all(),
                    ])->all(),
                ])->all(),
            ],
        ];
    }

    /**
     * Create a section from validated export data. Everything starts as a draft in the current tenant.
     *
     * @return array{section: Section, skippedMedia: list<array{card: string, url: string}>}
     */
    public function import(array $data): array
    {
        $skipped = [];
        $section = DB::transaction(function () use ($data, &$skipped) {
            $section = Section::create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'bag_id' => $data['bagId'] ?? null,
                'certificate_title' => $data['certificateTitle'] ?? null,
                'status' => 'draft',
                'order_index' => (Section::max('order_index') ?? 0) + 1,
            ]);
            $hasFinal = false;
            foreach ($data['skills'] ?? [] as $k => $s) {
                $skill = $section->skills()->create(['title' => $s['title'], 'icon' => $s['icon'] ?? null, 'status' => 'draft', 'order_index' => $k + 1]);
                foreach ($s['levels'] ?? [] as $n => $l) {
                    // A section has one final quiz; the first one in the file wins.
                    $final = ! $hasFinal && $l['type'] === 'quiz' && ($l['isFinalQuiz'] ?? false);
                    $hasFinal = $hasFinal || $final;
                    $level = $skill->levels()->create([
                        'title' => $l['title'],
                        'type' => $l['type'],
                        'pass_threshold' => $l['passThreshold'] ?? ($l['type'] === 'lesson' ? 0 : 70),
                        'xp_reward' => $l['xpReward'] ?? 20,
                        'is_final_quiz' => $final,
                        'status' => 'draft',
                        'order_index' => $n + 1,
                    ]);
                    foreach ($l['cards'] ?? [] as $i => $c) {
                        $items = [];
                        foreach ($c['media'] ?? [] as $m) {
                            $url = $this->media->importableUrl($m['type'], $m['url']);
                            if ($url === null) {
                                $skipped[] = ['card' => $c['title'], 'url' => $m['url']];
                            } else {
                                $items[] = ['type' => $m['type'], 'url' => $url, 'order_index' => count($items)];
                            }
                        }
                        $level->cards()->create([
                            'title' => $c['title'],
                            'body' => $c['body'],
                            'tip' => $c['tip'] ?? null,
                            'media_url' => MediaService::legacyUrl($items),
                            'order_index' => $i + 1,
                        ])->media()->createMany($items);
                    }
                    foreach ($l['rounds'] ?? [] as $i => $r) {
                        $round = $level->rounds()->create(['title' => $r['title'] ?? null, 'prompt' => $r['prompt'], 'initial_trust' => $r['initialTrust'], 'order_index' => $i + 1]);
                        foreach ($r['options'] as $j => $o) {
                            $round->options()->create([
                                'text' => $o['text'],
                                'is_correct' => $o['isCorrect'],
                                'is_neutral' => $o['isNeutral'],
                                'trust_impact' => $o['trustImpact'],
                                'feedback' => $o['feedback'] ?? null,
                                'xp_bonus' => $o['xpBonus'] ?? 0,
                                'order_index' => $j + 1,
                            ]);
                        }
                    }
                }
            }

            return $section;
        });

        return ['section' => $section, 'skippedMedia' => $skipped];
    }
}
