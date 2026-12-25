<?php

namespace G4\Image\Tests;

use G4\Image\Consts;
use G4\Image\Image;
use G4\Image\Process;
use G4\Image\StorageConfig;
use G4\Storage\Driver\DriverInterface;
use G4\Storage\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class ImageTest extends ImageTestCase
{
    /**
     * Uploaded files, remote path => content
     */
    private array $uploaded = [];

    protected function tearDown(): void
    {
        $_FILES = [];
    }

    private function image(string $driver, string $mimeType = Consts::IMAGE_PNG, ?string $stored = null): Image
    {
        $this->requireDriver($driver);

        $storageDriver = $this->createStub(DriverInterface::class);
        $storageDriver->method('put')->willReturnCallback(function ($localFile, $remoteFile) {
            $this->uploaded[$remoteFile] = file_get_contents($localFile);
            return true;
        });
        $storageDriver->method('get')->willReturnCallback(function ($localFile) use ($stored) {
            if ($stored === null) {
                return false;
            }
            is_dir(PATH_TMP) || mkdir(PATH_TMP);
            file_put_contents(PATH_TMP . $localFile, $stored);
            return PATH_TMP . $localFile;
        });

        return new Image(
            new Storage($storageDriver),
            new StorageConfig('storage', 'src/', 'org/', 'drv/'),
            'abcdefghijkl',
            $mimeType,
            $driver
        );
    }

    private function dataUri(string $binary, string $mimeType): string
    {
        return "data:$mimeType;base64," . base64_encode($binary);
    }

    private function uploadedOriginal(Image $image): string
    {
        $path = '/' . $image->getImagePath()->getOriginalPath();
        $this->assertSame([$path], array_keys($this->uploaded));
        return $this->uploaded[$path];
    }

    public static function formats(): array
    {
        $cases = [];
        foreach (['gd', 'imagick'] as $driver) {
            foreach (['png', 'gif', 'jpeg'] as $format) {
                $cases["$driver $format"] = [$driver, $format];
            }
        }
        return $cases;
    }

    #[DataProvider('formats')]
    public function testCreateFromBase64(string $driver, string $format): void
    {
        $binary = $this->quadrants($format);
        $image = $this->image($driver, '')
            ->setBase64Encoded($this->dataUri($binary, "image/$format"))
            ->createImageResourceFromBase64Encoded();

        $this->assertSame("image/$format", $image->getMimeType());
        $this->assertSame(120, $image->getWidth());
        $this->assertSame(80, $image->getHeight());
        $this->assertSame($binary, $image->getImageResource());
        $this->assertSame(base64_encode($binary), $image->getBase64Encoded());
    }

    public static function invalidBase64(): array
    {
        return [
            'missing'       => [null, 'Missing base64 encoded image.', 415],
            'invalid mime'  => ['data:image/webp;base64,AAAA', 'Image has unavailable MIME type.', 415],
            'invalid image' => ['data:image/png;base64,' . base64_encode('this is not an image'), 'Cannot create image from post data.', 400],
        ];
    }

    #[DataProvider('invalidBase64')]
    public function testCreateFromInvalidBase64(?string $value, string $message, int $code): void
    {
        $image = $this->image('gd')->setBase64Encoded($value);

        $this->expectExceptionMessage($message);
        $this->expectExceptionCode($code);
        $image->createImageResourceFromBase64Encoded();
    }

    public static function orientations(): array
    {
        [$r, $g, $b, $y] = [self::RED, self::GREEN, self::BLUE, self::YELLOW];
        $orientations = [
            1 => [[$r, $g, $b, $y], 120, 80],
            2 => [[$g, $r, $y, $b], 120, 80],
            3 => [[$y, $b, $g, $r], 120, 80],
            4 => [[$b, $y, $r, $g], 120, 80],
            5 => [[$r, $b, $g, $y], 80, 120],
            6 => [[$b, $r, $y, $g], 80, 120],
            7 => [[$y, $g, $b, $r], 80, 120],
            8 => [[$g, $y, $r, $b], 80, 120],
        ];
        $cases = [];
        foreach (['gd', 'imagick'] as $driver) {
            foreach ($orientations as $orientation => $expected) {
                $cases["$driver $orientation"] = [$driver, $orientation, ...$expected];
            }
        }
        return $cases;
    }

    #[DataProvider('orientations')]
    public function testOrientateAndSave(string $driver, int $orientation, array $expected, int $width, int $height): void
    {
        $image = $this->image($driver, Consts::IMAGE_JPEG)
            ->setBase64Encoded($this->dataUri($this->orientedJpeg($orientation), 'image/jpeg'))
            ->createImageResourceFromBase64Encoded(true)
            ->orientateAndSaveToOriginalPath();
        $result = $this->uploadedOriginal($image);

        $this->assertSize($width, $height, $result);
        $this->assertQuadrants($expected, $result);

        // viewers must not rotate already rotated image once again
        $exif = @exif_read_data('data:image/jpeg;base64,' . base64_encode($result));
        $this->assertContains($exif['Orientation'] ?? 0, [0, 1]);
    }

    #[DataProvider('drivers')]
    public function testResizeAndOrientate(string $driver): void
    {
        $image = $this->image($driver)
            ->setBase64Encoded($this->dataUri($this->orientedJpeg(6), 'image/jpeg'))
            ->createImageResourceFromBase64Encoded(true)
            ->resizeAndOrientate(60, 40);

        $this->assertSame(40, $image->getResizedImage()->width());
        $this->assertSame(60, $image->getResizedImage()->height());
    }

    #[DataProvider('drivers')]
    public function testResize(string $driver): void
    {
        $resized = $this->image($driver)->setImageResource($this->quadrants())->resize(30, 20)->getResizedImage();

        $this->assertSame([30, 20], [$resized->width(), $resized->height()]);
    }

    #[DataProvider('drivers')]
    public function testSizeIsReadFromResource(string $driver): void
    {
        $image = $this->image($driver)->setImageResource($this->quadrants());

        $this->assertSame([120, 80], [$image->getWidth(), $image->getHeight()]);
    }

    #[DataProvider('drivers')]
    public function testCropSourceAndSaveAsOriginal(string $driver): void
    {
        $image = $this->image($driver, Consts::IMAGE_PNG, $this->quadrants())->crop(30, 20, 5, 50);
        $result = $this->uploadedOriginal($image);

        $this->assertSize(30, 20, $result);
        $this->assertQuadrants(array_fill(0, 4, self::BLUE), $result);
        $this->assertFileDoesNotExist(PATH_TMP . md5($image->getImagePath()->getOriginalPath()));
    }

    #[DataProvider('drivers')]
    public function testRotateOriginal(string $driver): void
    {
        $image = $this->image($driver, Consts::IMAGE_PNG, $this->quadrants())
            ->rotate(Consts::NAME_ORIGINAL, 90, '#ffffff');
        $result = $this->uploadedOriginal($image);

        $this->assertSize(80, 120, $result);
        $this->assertQuadrants([self::GREEN, self::YELLOW, self::RED, self::BLUE], $result);
    }

    #[DataProvider('formats')]
    public function testRotateWithIntegerBackground(string $driver, string $format): void
    {
        $image = $this->image($driver, "image/$format", $this->quadrants($format))
            ->rotate(Consts::NAME_SOURCE, -90, 0);
        $result = current($this->uploaded);

        $this->assertSame(['/' . $image->getImagePath()->getSourcePath()], array_keys($this->uploaded));
        $this->assertSize(80, 120, $result);
        $this->assertQuadrants([self::BLUE, self::RED, self::YELLOW, self::GREEN], $result);
    }

    #[DataProvider('formats')]
    public function testResampledImageCanBeWrittenToFile(string $driver, string $format): void
    {
        $image = $this->image($driver, "image/$format", $this->quadrants($format))
            ->imageCopyResampled(60, 40, '#000000');
        $resampled = $image->getResourceFromName(Consts::NAME_RESAMPLED);
        $image->outputImage($resampled, 'result');
        $file = tempnam(sys_get_temp_dir(), 'g4');

        try {
            file_put_contents($file, $resampled);
            $this->assertStringEqualsFile($file, $this->uploaded['/result']);
            $this->assertSame("image/$format", mime_content_type($file));
        } finally {
            unlink($file);
        }
    }

    #[DataProvider('formats')]
    public function testEncodedResizedImageCanBeUsedAsResource(string $driver, string $format): void
    {
        $image = $this->image($driver, '')
            ->setBase64Encoded($this->dataUri($this->quadrants($format), "image/$format"))
            ->createImageResourceFromBase64Encoded()
            ->resizeAndOrientate(60.0, 40.0);
        $encoded = $image->getResizedImage()->encode();
        $image->setImageResource($encoded);

        $this->assertSame("image/$format", getimagesizefromstring((string) $encoded)['mime']);
        $this->assertSize(60, 40, (string) $image->getImageResource());

        if ($format === 'jpeg') {
            $process = new Process($driver);
            $this->assertSame(
                $process->imageJpeg($image->getResizedImage()->getImage(), null, Consts::QUALITY_JPEG),
                (string) $encoded
            );
        }
        // resource is still readable by the package
        $this->assertSame(30, $image->resize(30, 20)->getResizedImage()->width());
    }

    #[DataProvider('drivers')]
    public function testResampledImage(string $driver): void
    {
        $image = $this->image($driver, Consts::IMAGE_PNG, $this->quadrants())
            ->imageCopyResampled(40, 40, [255, 255, 255]);
        $resampled = $image->getResampledImage();
        $image->imageFilledRectangle(Consts::NAME_RESAMPLED, 0, 0);
        $image->imageSetTile(Consts::NAME_RESAMPLED, $this->quadrants('png', 20, 20));

        $this->assertSame($resampled, $image->getResourceFromName(Consts::NAME_RESAMPLED));
        $image->outputImage($resampled, 'result.png');
        $this->assertSize(40, 40, $this->uploaded['/result.png']);
        // 20x20 tile covers only the top left quadrant, which was red
        $this->assertPixel(self::YELLOW, $this->uploaded['/result.png'], 15, 15);
        $this->assertPixel(self::YELLOW, $this->uploaded['/result.png'], 30, 30);
    }

    #[DataProvider('formats')]
    public function testBase64EncodedSourceImage(string $driver, string $format): void
    {
        $image = $this->image($driver, "image/$format", $this->quadrants($format));
        $result = base64_decode($image->getBase64EncodedSourceImage());

        $this->assertSame("image/$format", getimagesizefromstring($result)['mime']);
        $this->assertQuadrants([self::RED, self::GREEN, self::BLUE, self::YELLOW], $result);
    }

    public function testSourceNotAvailable(): void
    {
        $this->expectExceptionMessage('not available for remote');
        $this->image('gd')->getImageSource();
    }

    private function fakeUpload(string $binary, string $type = 'image/png', ?int $size = null): string
    {
        $path = tempnam(sys_get_temp_dir(), 'g4');
        file_put_contents($path, $binary);
        $_FILES['files'] = ['type' => [$type], 'size' => [$size ?? strlen($binary)], 'tmp_name' => [$path]];
        return $path;
    }

    #[DataProvider('drivers')]
    public function testUpload(string $driver): void
    {
        $image = $this->image($driver);
        $binary = $this->quadrants();
        $path = $this->fakeUpload($binary);

        $this->assertSame(['code' => 200, 'photo' => $this->dataUri($binary, 'image/png')], $image->upload());
        $this->assertFileDoesNotExist($path);
    }

    public function testInvalidUploads(): void
    {
        $image = $this->image('gd');
        $uploads = [
            'not allowed'              => [$this->quadrants(), 'image/webp', null],
            'exceeds 12MB'             => [$this->quadrants(), 'image/png', Consts::MAX_FILE_SIZE + 1],
            'minimum width of 50px'    => [$this->quadrants('png', 40, 40), 'image/png', null],
        ];

        foreach ($uploads as $message => $upload) {
            $path = $this->fakeUpload(...$upload);
            try {
                $image->upload();
                $this->fail("Expected exception: $message");
            } catch (\PHPUnit\Framework\AssertionFailedError $e) {
                throw $e;
            } catch (\Exception $e) {
                $this->assertStringContainsString($message, $e->getMessage());
                $this->assertSame(400, $e->getCode());
            } finally {
                unlink($path);
            }
        }
    }
}
