<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CardsRequest;
use App\Http\Requests\Admin\LevelRequest;
use App\Http\Resources\Admin\LevelDetailResource;
use App\Http\Resources\Admin\LevelResource;
use App\Models\CardMedia;
use App\Models\LessonCard;
use App\Models\Level;
use App\Models\Skill;
use App\Services\MediaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LevelController extends Controller
{
    public function show(string $id)
    {
        return $this->detail(Level::findOrFail($id));
    }

    public function store(LevelRequest $request)
    {
        $d = $request->columns();
        $l = DB::transaction(function () use ($d) {
            $l = Level::create($d + ['order_index' => (Level::where('skill_id', $d['skill_id'])->max('order_index') ?? 0) + 1]);
            $this->clearOtherFinals($l);

            return $l;
        });

        return (new LevelResource($l))->response()->setStatusCode(201);
    }

    /** Copy a level with its cards (and media) or rounds (and options) as a new draft right after it. */
    public function duplicate(string $id)
    {
        $src = Level::with(['cards.media', 'rounds.options'])->findOrFail($id);

        $copy = DB::transaction(function () use ($src) {
            Level::where('skill_id', $src->skill_id)->where('order_index', '>', $src->order_index)->increment('order_index');
            $copy = $src->replicate(['cards_count', 'rounds_count']);
            $copy->title = $src->title.' (نسخة)';
            $copy->status = 'draft';
            $copy->is_final_quiz = false;
            $copy->order_index = $src->order_index + 1;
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

        return (new LevelResource($copy))->response()->setStatusCode(201);
    }

    public function update(LevelRequest $request, string $id)
    {
        $l = Level::findOrFail($id);
        $previousType = $l->type;
        DB::transaction(function () use ($l, $request, $previousType) {
            $l->update($request->columns());
            $this->clearOtherFinals($l);
            // P6: When changing level type, remove content that no longer applies.
            $newType = $request->validated('type') ?? $previousType;
            if ($newType !== $previousType) {
                if ($previousType === 'lesson' && $newType !== 'lesson') {
                    $l->cards()->delete();
                }
                if ($newType === 'lesson' && $previousType !== 'lesson') {
                    $l->rounds()->delete(); // options cascade via FK
                }
            }
        });

        return new LevelResource($l);
    }

    public function destroy(string $id)
    {
        Level::findOrFail($id)->delete();

        return response()->noContent();
    }

    public function saveCards(CardsRequest $request, string $id, MediaService $media)
    {
        $l = Level::findOrFail($id);
        // Collect the media files the replaced cards point at, so unreferenced
        // files can be removed from storage after the transaction.
        $previousCards = $l->cards()->with('media')->get();
        $previousUrls = $previousCards
            ->flatMap(fn ($card) => $card->media->pluck('url')->push($card->media_url))
            ->filter()
            ->unique()
            ->all();

        DB::transaction(function () use ($l, $request) {
            // Delete old cards (card_media rows cascade via FK).
            $l->cards()->delete();
            foreach ($request->validated('cards') as $i => $c) {
                // New clients send a media list; legacy clients send a single
                // mediaUrl. The list wins when both are present.
                $items = $c['media'] ?? [];
                if ($items === [] && ($c['mediaUrl'] ?? null)) {
                    $items = [['type' => CardMedia::TYPE_IMAGE, 'url' => $c['mediaUrl'], 'order_index' => 0]];
                }

                // Normalize YouTube links (watch/shorts/youtu.be/...) to the
                // canonical embed URL the app plays in its WebView.
                foreach ($items as $j => $m) {
                    if (($m['type'] ?? null) === CardMedia::TYPE_YOUTUBE) {
                        $videoId = self::extractYouTubeId($m['url']);
                        if ($videoId === null) {
                            throw ValidationException::withMessages([
                                "cards.{$i}.media.{$j}.url" => 'رابط يوتيوب غير صالح. الصق رابط فيديو صحيح من يوتيوب.',
                            ]);
                        }
                        $items[$j]['url'] = 'https://www.youtube-nocookie.com/embed/'.$videoId;
                    }
                }

                $card = $l->cards()->create([
                    'title' => $c['title'],
                    'body' => $c['body'],
                    'tip' => $c['tip'] ?? null,
                    // Legacy single-image column: first image if any, else the
                    // first video/audio — documents and YouTube links have no
                    // legacy-column value. Keeps older app versions working.
                    'media_url' => collect($items)->firstWhere('type', CardMedia::TYPE_IMAGE)['url']
                        ?? collect($items)->firstWhere('type', CardMedia::TYPE_VIDEO)['url']
                        ?? collect($items)->firstWhere('type', CardMedia::TYPE_AUDIO)['url']
                        ?? null,
                    'order_index' => $i + 1,
                ]);

                foreach ($items as $j => $m) {
                    CardMedia::create([
                        'card_id' => $card->id,
                        'type' => $m['type'] ?? CardMedia::TYPE_IMAGE,
                        'url' => $m['url'],
                        'order_index' => $m['order_index'] ?? $j,
                    ]);
                }
            }
        });

        // Delete replaced files that nothing references anymore (a file shared
        // with another card, or kept on a new card, must survive).
        foreach ($previousUrls as $url) {
            $referenced = LessonCard::where('media_url', $url)->exists()
                || CardMedia::where('url', $url)->exists();
            if ($referenced) {
                continue;
            }
            $path = $media->pathFromUrl($url);
            if ($path && Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }

        return $this->detail($l);
    }

    /** Extract a YouTube video id from watch/shorts/live/embed/youtu.be URLs. */
    private static function extractYouTubeId(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if ($parts === false || empty($parts['host'])) {
            return null;
        }

        $host = strtolower($parts['host']);
        $path = trim($parts['path'] ?? '', '/');
        $candidate = null;

        if ($host === 'youtu.be') {
            $candidate = explode('/', $path)[0] ?? null;
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'www.youtube-nocookie.com', 'youtube-nocookie.com'], true)) {
            if ($path === 'watch') {
                parse_str($parts['query'] ?? '', $query);
                $candidate = $query['v'] ?? null;
            } else {
                $segments = explode('/', $path);
                if (count($segments) >= 2 && in_array($segments[0], ['embed', 'shorts', 'live', 'v'], true)) {
                    $candidate = $segments[1];
                }
            }
        }

        return $candidate !== null && preg_match('/^[A-Za-z0-9_-]{6,20}$/', $candidate) ? $candidate : null;
    }

    /** Only one final quiz per section. */
    private function clearOtherFinals(Level $l): void
    {
        if (! $l->is_final_quiz) {
            return;
        }
        $skillIds = Skill::where('section_id', $l->skill->section_id)->pluck('id');
        Level::whereIn('skill_id', $skillIds)->where('id', '!=', $l->id)->update(['is_final_quiz' => false]);
    }

    private function detail(Level $l): LevelDetailResource
    {
        return new LevelDetailResource($l->load(['cards.media', 'rounds.options'])->loadCount(['cards', 'rounds']));
    }
}
