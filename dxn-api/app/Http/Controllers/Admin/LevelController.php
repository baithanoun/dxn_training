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
use App\Services\ContentCopier;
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

    /** Copy a level with its content as a new draft right after it. */
    public function duplicate(string $id, ContentCopier $copier)
    {
        return (new LevelResource($copier->duplicateLevel(Level::findOrFail($id))))->response()->setStatusCode(201);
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
                        $items[$j]['url'] = MediaService::youTubeEmbedUrl($m['url'])
                            ?? throw ValidationException::withMessages([
                                "cards.{$i}.media.{$j}.url" => 'رابط يوتيوب غير صالح. الصق رابط فيديو صحيح من يوتيوب.',
                            ]);
                    }
                }

                $card = $l->cards()->create([
                    'title' => $c['title'],
                    'body' => $c['body'],
                    'tip' => $c['tip'] ?? null,
                    'media_url' => MediaService::legacyUrl($items),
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
