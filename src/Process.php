<?php

namespace G4\Image;

use Intervention\Image\Alignment;
use Intervention\Image\Colors\Rgb\Color;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Encoders\GifEncoder;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ColorInterface;
use Intervention\Image\Interfaces\EncodedImageInterface;

class Process
{

    /**
     * @var  \Intervention\Image\ImageManager
     */
    private $imageManager;

    /**
     * @var string
     */
    private $driver;

    /**
     * @param string $driver "gd" or "imagick"
     */
    public function __construct($driver = Consts::DEFAULT_DRIVER)
    {
        $this->driver = strtolower($driver);
        $driverClass = match ($this->driver) {
            'gd'      => GdDriver::class,
            'imagick' => ImagickDriver::class,
            default   => throw new \InvalidArgumentException('Image driver ' . $driver . ' is not supported'),
        };

        // Orientation is handled explicitly in \G4\Image\Image and only static images are supported
        $this->imageManager = new ImageManager($driverClass, autoOrientation: false, decodeAnimation: false);
    }

    /**
     * Area outside of the image is ignored. Crops from the center if both $x and $y are null.
     * @param \Intervention\Image\Image $image
     * @param integer $width
     * @param integer $height
     * @param integer $x
     * @param integer $y
     * @return \Intervention\Image\Image
     */
    public function crop($image, $width, $height, $x, $y)
    {
        if ($x === null && $y === null) {
            return $image->crop((int) $width, (int) $height, alignment: Alignment::CENTER);
        }

        $left   = max(0, (int) $x);
        $top    = max(0, (int) $y);
        $right  = min($image->width(), (int) $x + (int) $width);
        $bottom = min($image->height(), (int) $y + (int) $height);

        if ($right <= $left || $bottom <= $top) {
            throw new \InvalidArgumentException('Crop area is outside of the image');
        }

        return $image->crop($right - $left, $bottom - $top, $left, $top);
    }

    /**
     * @param \Intervention\Image\Image $image
     * @return resource
     */
    public function getImageResource($image)
    {
        return $image->core()->native();
    }

    /**
     * @param \Intervention\Image\Image $image
     * @param integer $dstW
     * @param integer $dstH
     * @param mixed $background
     * @return \Intervention\Image\Image
     */
    public function imageCopyResampled($image, $dstW, $dstH, $background)
    {
        $imgBgd = $this->imageCreateTrueColor($dstW, $dstH, $background);
        $image->cover((int) $dstW, (int) $dstH);
        return $this->imageSetTile($imgBgd, $image);
    }

    /**
     * @param integer $width
     * @param integer $height
     * @param mixed $background
     * @return \Intervention\Image\Image
     */
    public function imageCreateTrueColor($width, $height, $background = null)
    {
        return $this->imageManager
            ->createImage((int) $width, (int) $height)
            ->fill($this->createColor($background));
    }

    /**
     * @param mixed $image
     * @param integer $x1
     * @param integer $x2
     * @param integer $y1
     * @param integer $y2
     * @return \Intervention\Image\Image
     */
    public function imageFilledRectangle($image, $x1, $y1, $x2, $y2)
    {
        return $this->make($image)->drawRectangle(function ($rectangle) use ($x1, $y1, $x2, $y2) {
            $rectangle->at((int) min($x1, $x2), (int) min($y1, $y2));
            $rectangle->size((int) abs($x2 - $x1), (int) abs($y2 - $y1));
            $rectangle->background($this->createColor(Consts::TRANSPARENT_WHITE_COLOR));
        });
    }

    /**
     * Returns string or boolean
     * @param \Intervention\Image\Image $image
     * @param string $filename
     * @return mixed
     */
    public function imageGif($image, $filename = null)
    {
        $img = $image->encode(new GifEncoder());
        return $this->getEncodedImage($img, $filename);
    }

    /**
     * Returns string or boolean
     * @param \Intervention\Image\Image $image
     * @param string $filename
     * @param integer $quality
     * @return mixed
     */
    public function imageJpeg($image, $filename = null, $quality = null)
    {
        $img = $image->encode(new JpegEncoder($quality ?? Consts::QUALITY_JPEG));
        return $this->getEncodedImage($img, $filename);
    }

    /**
     * Returns string or boolean
     * @param \Intervention\Image\Image $image
     * @param string $filename
     * @param integer $quality ignored, PNG is lossless
     * @return mixed
     */
    public function imagePng($image, $filename = null, $quality = null)
    {
        $img = $image->encode(new PngEncoder());
        return $this->getEncodedImage($img, $filename);
    }

    /**
     * @param \Intervention\Image\Image $image
     * @param mixed $tile
     * @return \Intervention\Image\Image
     */
    public function imageSetTile($image, $tile)
    {
        return $image->insert($this->make($tile), alignment: Alignment::TOP_LEFT);
    }

    /**
     * @param mixed $image
     * @return \Intervention\Image\Image
     */
    public function make($image)
    {
        if ($image instanceof ProcessedImage) {
            return $image->getImage();
        }

        // Must be checked first, a path like /tmp/d41d8cd9 is also a valid base64 string
        if (is_string($image) && strlen($image) <= PHP_MAXPATHLEN && is_file($image)) {
            return $this->imageManager->decodePath($image);
        }

        return $this->imageManager->decode($image);
    }

    /**
     * @param \Intervention\Image\Image $image
     * @param integer $width
     * @param integer $height
     * @return \Intervention\Image\Image
     */
    public function resize($image, $width, $height)
    {
        return $image->resize(
            $width === null ? null : (int) $width,
            $height === null ? null : (int) $height
        );
    }

    /**
     * @param \Intervention\Image\Image $image
     * @param float $angle counter-clockwise
     * @param mixed $bgdColor
     * @return \Intervention\Image\Image
     */
    public function rotate($image, $angle, $bgdColor = null)
    {
        // Intervention Image rotates clockwise
        return $image->rotate(-1 * (float) $angle, $this->createColor($bgdColor));
    }

    /**
     * @param mixed $color null (transparent), [r, g, b], [r, g, b, a], color string or ARGB integer
     * @return string|ColorInterface
     */
    private function createColor($color)
    {
        $color = $color ?? Consts::TRANSPARENT_WHITE_COLOR;

        if (is_int($color)) {
            $alpha = ($color >> 24) & 0xFF;
            // 0 is opaque and 127 is transparent in GD, 255 is opaque and 0 is transparent in Imagick
            $alpha = $this->driver === 'gd' ? 1 - min($alpha, 127) / 127 : $alpha / 255;
            return new Color(($color >> 16) & 0xFF, ($color >> 8) & 0xFF, $color & 0xFF, $alpha);
        }

        if (is_array($color) && in_array(count($color), [3, 4])) {
            [$red, $green, $blue, $alpha] = array_pad(array_values($color), 4, 1);
            return new Color((int) $red, (int) $green, (int) $blue, (float) $alpha);
        }

        if (is_string($color) || $color instanceof ColorInterface) {
            return $color;
        }

        throw new \InvalidArgumentException('Color format is not supported');
    }

    /**
     * Returns encoded string, or true if image is saved to file
     * @param EncodedImageInterface $encodedImage
     * @param string $filename
     * @return mixed
     */
    private function getEncodedImage(EncodedImageInterface $encodedImage, $filename)
    {
        if ($filename != null) {
            $encodedImage->save($filename);
            return true;
        }
        return $encodedImage->toString();
    }
}
