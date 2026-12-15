<?php

namespace Tests\Unit;

use App\Support\LogoPalette;
use PHPUnit\Framework\TestCase;

class LogoPaletteTest extends TestCase
{
    public function test_dominant_colors_become_primary_and_secondary(): void
    {
        $palette = LogoPalette::fromUrl($this->pngDataUri([
            ['#7a1e3f', 84],
            ['#2e7d6b', 36],
        ]));

        $this->assertSame(['primary' => '#7a1e3f', 'secondary' => '#2e7d6b'], $palette);
    }

    public function test_single_color_logo_lightens_secondary_toward_white(): void
    {
        $palette = LogoPalette::fromUrl($this->pngDataUri([
            ['#69163d', 120],
        ]));

        $this->assertNotNull($palette);
        $this->assertSame('#69163d', $palette['primary']);
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $palette['secondary']);
        $this->assertNotSame($palette['primary'], $palette['secondary']);

        $secondary = sscanf($palette['secondary'], '#%02x%02x%02x');
        $primary = sscanf($palette['primary'], '#%02x%02x%02x');
        foreach ($secondary as $index => $channel) {
            $this->assertGreaterThanOrEqual($primary[$index], $channel);
        }
    }

    public function test_white_background_is_ignored(): void
    {
        $palette = LogoPalette::fromUrl($this->pngDataUri([
            ['#ffffff', 60],
            ['#69163d', 60],
        ]));

        $this->assertNotNull($palette);
        $this->assertSame('#69163d', $palette['primary']);
    }

    public function test_unusable_urls_return_null(): void
    {
        $this->assertNull(LogoPalette::fromUrl(null));
        $this->assertNull(LogoPalette::fromUrl(''));
        $this->assertNull(LogoPalette::fromUrl('data:image/png;base64,not-a-png'));
    }

    /**
     * @param  array<int, array{0: string, 1: int}>  $bands  [hex color, width] vertical bands, height 120
     */
    private function pngDataUri(array $bands): string
    {
        $height = 120;
        $width = array_sum(array_column($bands, 1));

        $image = imagecreatetruecolor($width, $height);
        $x = 0;
        foreach ($bands as [$hex, $bandWidth]) {
            $rgb = sscanf($hex, '#%02x%02x%02x');
            $color = imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]);
            imagefilledrectangle($image, $x, 0, $x + $bandWidth - 1, $height - 1, $color);
            $x += $bandWidth;
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
