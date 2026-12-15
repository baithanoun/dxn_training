<?php

namespace App\Support;

class LogoPalette
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    private const FETCH_TIMEOUT_SECONDS = 5;

    /**
     * Derive a two-color brand palette from a logo image.
     *
     * Near-white/near-black/transparent pixels are ignored (logos usually sit
     * on a white background), the rest is quantized and the dominant buckets
     * win. Returns null when the image cannot be fetched or decoded, so a
     * broken logo URL never blocks saving.
     *
     * @return array{primary: string, secondary: string}|null
     */
    public static function fromUrl(?string $url): ?array
    {
        $url = is_string($url) ? trim($url) : '';
        if ($url === '' || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $context = stream_context_create([
            'http' => [
                'timeout' => self::FETCH_TIMEOUT_SECONDS,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $contents = @file_get_contents($url, false, $context, 0, self::MAX_BYTES);

        if (! is_string($contents) || $contents === '') {
            return null;
        }

        $image = @imagecreatefromstring($contents);
        if ($image === false) {
            return null;
        }

        try {
            return self::dominantColors($image);
        } finally {
            imagedestroy($image);
        }
    }

    /**
     * @return array{primary: string, secondary: string}|null
     */
    private static function dominantColors(\GdImage $image): ?array
    {
        $width = imagesx($image);
        $height = imagesy($image);
        if ($width <= 0 || $height <= 0) {
            return null;
        }

        // Sample on a coarse grid: enough for a palette, cheap on big images.
        $step = max(1, (int) floor(min($width, $height) / 48));

        /** @var array<int, array{count: int, r: int, g: int, b: int}> $buckets */
        $buckets = [];
        for ($y = 0; $y < $height; $y += $step) {
            for ($x = 0; $x < $width; $x += $step) {
                $rgba = imagecolorsforindex($image, imagecolorat($image, $x, $y));
                if (($rgba['alpha'] ?? 0) > 120) {
                    continue;
                }
                [$r, $g, $b] = [$rgba['red'], $rgba['green'], $rgba['blue']];
                $isNearWhite = $r >= 240 && $g >= 240 && $b >= 240;
                $isNearBlack = $r <= 12 && $g <= 12 && $b <= 12;
                if ($isNearWhite || $isNearBlack) {
                    continue;
                }

                $key = (($r >> 5) << 6) | (($g >> 5) << 3) | ($b >> 5);
                $buckets[$key] ??= ['count' => 0, 'r' => 0, 'g' => 0, 'b' => 0];
                $buckets[$key]['count']++;
                $buckets[$key]['r'] += $r;
                $buckets[$key]['g'] += $g;
                $buckets[$key]['b'] += $b;
            }
        }

        if ($buckets === []) {
            return null;
        }

        usort($buckets, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        $average = fn (array $bucket): array => [
            (int) round($bucket['r'] / $bucket['count']),
            (int) round($bucket['g'] / $bucket['count']),
            (int) round($bucket['b'] / $bucket['count']),
        ];

        $primary = $average($buckets[0]);

        $secondary = null;
        foreach (array_slice($buckets, 1) as $bucket) {
            $candidate = $average($bucket);
            $distance = sqrt(
                ($candidate[0] - $primary[0]) ** 2
                + ($candidate[1] - $primary[1]) ** 2
                + ($candidate[2] - $primary[2]) ** 2
            );
            if ($distance > 90) {
                $secondary = $candidate;
                break;
            }
        }

        // Single-color logo: lighten the primary toward white for the accent.
        $secondary ??= array_map(
            fn (int $channel): int => (int) round($channel + (255 - $channel) * 0.4),
            $primary,
        );

        return [
            'primary' => self::toHex($primary),
            'secondary' => self::toHex($secondary),
        ];
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    private static function toHex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2]);
    }
}
