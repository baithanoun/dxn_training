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

    /**
     * Value of the legacy single-media column: the first image, else the first video or audio.
     * Documents and YouTube links have none. Keeps older app versions working.
     */
    public static function legacyUrl(array $items): ?string
    {
        foreach ([CardMedia::TYPE_IMAGE, CardMedia::TYPE_VIDEO, CardMedia::TYPE_AUDIO] as $type) {
            if ($found = collect($items)->firstWhere('type', $type)) {
                return $found['url'];
            }
        }

        return null;
    }

    /** The URL to store for media in an imported file, or null when it is not a file of this server or YouTube. */
    public function importableUrl(string $type, string $url): ?string
    {
        if ($type === CardMedia::TYPE_YOUTUBE) {
            return self::youTubeEmbedUrl($url);
        }
        $host = parse_url($url, PHP_URL_HOST);
        if ($host !== null && ! in_array($host, [request()->getHost(), parse_url((string) config('app.url'), PHP_URL_HOST)], true)) {
            return null;
        }
        $path = $this->pathFromUrl($url);

        return $path !== null && ! str_contains($path, '..') && Storage::disk('public')->exists($path)
            ? Storage::disk('public')->url($path)
            : null;
    }

    /** Canonical embed URL of any YouTube link, which the app plays in its WebView. */
    public static function youTubeEmbedUrl(string $url): ?string
    {
        $id = self::extractYouTubeId($url);

        return $id === null ? null : 'https://www.youtube-nocookie.com/embed/'.$id;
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
}
