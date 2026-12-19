<?php

namespace App\Services;

use App\Models\CardMedia;
use App\Models\LessonCard;
use Illuminate\Support\Facades\Storage;

class MediaService
{
    /**
     * Turn a stored media path into an absolute URL for API responses.
     */
    public static function absoluteUrl(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return $value;
        }

        return url('/'.ltrim($value, '/'));
    }

    /**
     * Serialize a card's media list for API responses. Cards that only carry the
     * legacy single `media_url` (seeded or pre-multi-media data) get one
     * synthesized image entry so clients have a single shape to render.
     *
     * @return array<int, array{id: string, type: string, url: string|null, orderIndex: int}>
     */
    public static function mediaList(LessonCard $card): array
    {
        if ($card->media->isNotEmpty()) {
            return $card->media
                ->filter(fn (CardMedia $m) => self::absoluteUrl($m->url) !== null)
                ->sortBy([['order_index', 'asc'], ['id', 'asc']])
                ->map(fn (CardMedia $m) => [
                    'id' => (string) $m->id,
                    'type' => $m->type,
                    'url' => self::absoluteUrl($m->url),
                    'orderIndex' => $m->order_index,
                ])
                ->values()
                ->all();
        }

        if ($card->media_url) {
            return [[
                'id' => 'legacy-'.$card->id,
                'type' => CardMedia::TYPE_IMAGE,
                'url' => self::absoluteUrl($card->media_url),
                'orderIndex' => 0,
            ]];
        }

        return [];
    }

    /**
     * Map a public-disk URL back to a media/ path. Anything outside media/ is ignored.
     */
    public function pathFromUrl(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $marker = '/storage/';
        $position = strpos($url, $marker);
        if ($position === false) {
            return null;
        }

        $path = ltrim(substr($url, $position + strlen($marker)), '/');

        return str_starts_with($path, 'media/') ? $path : null;
    }
}
