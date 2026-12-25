<?php

namespace G4\Image\Tests;

use PHPUnit\Framework\TestCase;

abstract class ImageTestCase extends TestCase
{
    protected const RED    = [255, 0, 0];
    protected const GREEN  = [0, 255, 0];
    protected const BLUE   = [0, 0, 255];
    protected const YELLOW = [255, 255, 0];
    protected const WHITE  = [255, 255, 255];

    public static function drivers(): array
    {
        return ['gd' => ['gd'], 'imagick' => ['imagick']];
    }

    protected function requireDriver(string $driver): void
    {
        if (!extension_loaded($driver)) {
            $this->markTestSkipped("Extension $driver is not loaded");
        }
    }

    /**
     * Quadrants: red (top left), green (top right), blue (bottom left), yellow (bottom right)
     */
    protected function quadrants(string $format = 'png', int $width = 120, int $height = 80): string
    {
        $gd = imagecreatetruecolor($width, $height);
        foreach ([[self::RED, self::GREEN], [self::BLUE, self::YELLOW]] as $row => $colors) {
            foreach ($colors as $column => $rgb) {
                $x = intdiv($width, 2) * $column;
                $y = intdiv($height, 2) * $row;
                imagefilledrectangle($gd, $x, $y, $x + $width, $y + $height, imagecolorallocate($gd, ...$rgb));
            }
        }

        ob_start();
        match ($format) {
            'png'  => imagepng($gd),
            'gif'  => imagegif($gd),
            'jpeg' => imagejpeg($gd, null, 100),
        };
        return ob_get_clean();
    }

    /**
     * JPEG with EXIF orientation tag
     */
    protected function orientedJpeg(int $orientation): string
    {
        $tiff = "II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVvv', 0x0112, 3, 1, $orientation, 0) . pack('V', 0);
        $exif = "Exif\0\0" . $tiff;
        $jpeg = $this->quadrants('jpeg');

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
    }

    /**
     * @param array $expected colors of the top left, top right, bottom left and bottom right quadrant
     */
    protected function assertQuadrants(array $expected, string $binary): void
    {
        [$width, $height] = getimagesizefromstring($binary);
        $points = [[1, 1], [3, 1], [1, 3], [3, 3]];

        foreach ($points as $i => [$x, $y]) {
            $this->assertPixel($expected[$i], $binary, intdiv($width * $x, 4), intdiv($height * $y, 4));
        }
    }

    protected function assertPixel(array $rgb, string $binary, int $x, int $y): void
    {
        $gd = imagecreatefromstring($binary);
        $pixel = imagecolorsforindex($gd, imagecolorat($gd, $x, $y));

        // JPEG is lossy
        foreach (['red', 'green', 'blue'] as $i => $channel) {
            $this->assertEqualsWithDelta($rgb[$i], $pixel[$channel], 8, "$channel at $x,$y");
        }
    }

    protected function assertSize(int $width, int $height, string $binary): void
    {
        $this->assertSame([$width, $height], array_slice(getimagesizefromstring($binary), 0, 2));
    }
}
