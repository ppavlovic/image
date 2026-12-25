<?php

namespace G4\Image\Tests;

use G4\Image\Consts;
use G4\Image\Process;
use PHPUnit\Framework\Attributes\DataProvider;

class ProcessTest extends ImageTestCase
{
    private function process(string $driver): Process
    {
        $this->requireDriver($driver);
        return new Process($driver);
    }

    public function testUnknownDriver(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Process('unknown');
    }

    #[DataProvider('drivers')]
    public function testMakeFromSupportedSources(string $driver): void
    {
        $process = $this->process($driver);
        $binary = $this->quadrants();
        $image = $process->make($binary);

        // path made only of base64 characters
        $path = '/tmp/' . md5(uniqid('', true));
        file_put_contents($path, $binary);

        try {
            $sources = [
                'path'     => $path,
                'base64'   => base64_encode($binary),
                'data uri' => 'data:image/png;base64,' . base64_encode($binary),
                'resource' => $process->getImageResource($image),
            ];
            foreach ($sources as $name => $source) {
                $this->assertQuadrants(
                    [self::RED, self::GREEN, self::BLUE, self::YELLOW],
                    $process->imagePng($process->make($source))
                );
            }
        } finally {
            unlink($path);
        }

        $this->assertSame($image, $process->make($image));
    }

    #[DataProvider('drivers')]
    public function testMakeDoesNotApplyExifOrientation(string $driver): void
    {
        $image = $this->process($driver)->make($this->orientedJpeg(6));

        $this->assertSame([120, 80], [$image->width(), $image->height()]);
    }

    #[DataProvider('drivers')]
    public function testCrop(string $driver): void
    {
        $process = $this->process($driver);
        $result = $process->imagePng($process->crop($process->make($this->quadrants()), 30, 20, 70, 10));

        $this->assertSize(30, 20, $result);
        $this->assertQuadrants(array_fill(0, 4, self::GREEN), $result);
    }

    #[DataProvider('drivers')]
    public function testCropFromCenterWithoutPosition(string $driver): void
    {
        $process = $this->process($driver);
        $result = $process->imagePng($process->crop($process->make($this->quadrants()), 40, 40, null, null));

        $this->assertSize(40, 40, $result);
        $this->assertQuadrants([self::RED, self::GREEN, self::BLUE, self::YELLOW], $result);
    }

    #[DataProvider('drivers')]
    public function testCropIsLimitedToImage(string $driver): void
    {
        $process = $this->process($driver);
        $result = $process->imagePng($process->crop($process->make($this->quadrants()), 100, 100, 70, 50));

        $this->assertSize(50, 30, $result);
        $this->assertQuadrants(array_fill(0, 4, self::YELLOW), $result);
    }

    #[DataProvider('drivers')]
    public function testCropOutsideOfImage(string $driver): void
    {
        $process = $this->process($driver);

        $this->expectException(\InvalidArgumentException::class);
        $process->crop($process->make($this->quadrants()), 10, 10, 500, 500);
    }

    #[DataProvider('drivers')]
    public function testResizeIgnoresAspectRatio(string $driver): void
    {
        $process = $this->process($driver);
        $result = $process->imagePng($process->resize($process->make($this->quadrants()), 60, 60));

        $this->assertSize(60, 60, $result);
        $this->assertQuadrants([self::RED, self::GREEN, self::BLUE, self::YELLOW], $result);
    }

    #[DataProvider('drivers')]
    public function testRotateIsCounterClockwise(string $driver): void
    {
        $process = $this->process($driver);
        $result = $process->imagePng($process->rotate($process->make($this->quadrants()), 90, '#ffffff'));

        $this->assertSize(80, 120, $result);
        $this->assertQuadrants([self::GREEN, self::YELLOW, self::RED, self::BLUE], $result);
    }

    public static function backgrounds(): array
    {
        $backgrounds = [
            'hex'        => ['#0000ff', self::BLUE, 0],
            'rgb'        => ['rgb(0, 0, 255)', self::BLUE, 0],
            'array'      => [[0, 0, 255], self::BLUE, 0],
            'rgba array' => [[0, 0, 255, 1], self::BLUE, 0],
            'null'       => [null, null, 127],
        ];
        $cases = [];
        foreach (['gd', 'imagick'] as $driver) {
            foreach ($backgrounds as $name => $background) {
                $cases["$driver $name"] = [$driver, ...$background];
            }
        }
        return $cases;
    }

    #[DataProvider('backgrounds')]
    public function testBackgroundFormats(string $driver, mixed $background, ?array $rgb, int $alpha): void
    {
        $process = $this->process($driver);
        $canvas = $process->imagePng($process->imageCreateTrueColor(20, 10, $background));
        $rotated = $process->imagePng($process->rotate($process->make($this->quadrants()), 45, $background));

        $this->assertSize(20, 10, $canvas);
        foreach ([$canvas, $rotated] as $result) {
            $gd = imagecreatefromstring($result);
            $this->assertSame($alpha, imagecolorsforindex($gd, imagecolorat($gd, 1, 1))['alpha']);
            if ($rgb !== null) {
                $this->assertPixel($rgb, $result, 1, 1);
            }
        }
    }

    public static function integerBackgrounds(): array
    {
        return [
            'gd opaque'           => ['gd', 0x000000FF, self::BLUE, 0],
            'gd transparent'      => ['gd', 0x7F0000FF, null, 127],
            'imagick transparent' => ['imagick', 0, null, 127],
            'imagick opaque'      => ['imagick', 0xFF0000FF, self::BLUE, 0],
        ];
    }

    #[DataProvider('integerBackgrounds')]
    public function testIntegerBackground(string $driver, int $background, ?array $rgb, int $alpha): void
    {
        $this->testBackgroundFormats($driver, $background, $rgb, $alpha);
    }

    #[DataProvider('drivers')]
    public function testUnsupportedBackground(string $driver): void
    {
        $process = $this->process($driver);

        $this->expectException(\InvalidArgumentException::class);
        $process->imageCreateTrueColor(20, 10, new \stdClass());
    }

    #[DataProvider('drivers')]
    public function testImageCopyResampledCoversWholeCanvas(string $driver): void
    {
        $process = $this->process($driver);
        $result = $process->imagePng(
            $process->imageCopyResampled($process->make($this->quadrants()), 40, 40, [255, 255, 255])
        );

        $this->assertSize(40, 40, $result);
        $this->assertQuadrants([self::RED, self::GREEN, self::BLUE, self::YELLOW], $result);
    }

    #[DataProvider('drivers')]
    public function testImageSetTileInsertsAtTopLeft(string $driver): void
    {
        $process = $this->process($driver);
        $canvas = $process->imageCreateTrueColor(100, 100, '#ffffff');
        $tile = $process->imageCreateTrueColor(50, 50, '#ff0000');
        $result = $process->imagePng($process->imageSetTile($canvas, $tile));

        $this->assertSize(100, 100, $result);
        $this->assertQuadrants([self::RED, self::WHITE, self::WHITE, self::WHITE], $result);
    }

    #[DataProvider('drivers')]
    public function testTransparentFilledRectangleKeepsImage(string $driver): void
    {
        $process = $this->process($driver);
        $image = $process->imageFilledRectangle($process->make($this->quadrants()), 0, 0, 120, 80);

        $this->assertQuadrants(
            [self::RED, self::GREEN, self::BLUE, self::YELLOW],
            $process->imagePng($image)
        );
    }

    #[DataProvider('drivers')]
    public function testEncodeToStringAndFile(string $driver): void
    {
        $process = $this->process($driver);
        $image = $process->make($this->quadrants());
        $file = tempnam(sys_get_temp_dir(), 'g4');

        try {
            foreach (['imageJpeg' => 'image/jpeg', 'imagePng' => 'image/png', 'imageGif' => 'image/gif'] as $method => $mime) {
                $this->assertSame($mime, getimagesizefromstring($process->$method($image))['mime']);
                $this->assertTrue($process->$method($image, $file));
                $this->assertSame($mime, mime_content_type($file));
            }
        } finally {
            unlink($file);
        }
    }

    #[DataProvider('drivers')]
    public function testJpegQuality(string $driver): void
    {
        $process = $this->process($driver);
        $image = $process->make($this->quadrants());

        $this->assertSame(
            $process->imageJpeg($image, null, Consts::QUALITY_JPEG),
            $process->imageJpeg($image)
        );
        $this->assertLessThan(
            strlen($process->imageJpeg($image)),
            strlen($process->imageJpeg($image, null, 10))
        );
    }
}
