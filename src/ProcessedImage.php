<?php

namespace G4\Image;

use Intervention\Image\Encoders\GifEncoder;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Interfaces\EncodedImageInterface;
use Intervention\Image\Interfaces\EncoderInterface;
use Intervention\Image\Interfaces\ImageInterface;

/**
 * Keeps behavior of Intervention Image 2 that consumers rely on: the image can be
 * used as a string and is encoded with the package default quality.
 * Everything else is forwarded to the Intervention image, which is a final class.
 *
 * @mixin \Intervention\Image\Image
 */
class ProcessedImage implements \Stringable
{
    /**
     * @var ImageInterface
     */
    private $image;

    /**
     * @var string|null
     */
    private $mimeType;

    /**
     * @param ImageInterface $image
     * @param string|null $mimeType format used when encoder is not specified, JPEG by default
     */
    public function __construct(ImageInterface $image, $mimeType = null)
    {
        $this->image = $image;
        $this->mimeType = $mimeType;
    }

    /**
     * @param string $name
     * @param array $arguments
     * @return mixed
     */
    public function __call($name, $arguments)
    {
        $result = $this->image->$name(...$arguments);

        return $result === $this->image ? $this : $result;
    }

    /**
     * @return string
     */
    public function __toString(): string
    {
        return $this->encode()->toString();
    }

    /**
     * @param EncoderInterface|null $encoder
     * @return EncodedImageInterface
     */
    public function encode(?EncoderInterface $encoder = null)
    {
        return $this->image->encode($encoder ?? match ($this->mimeType) {
            Consts::IMAGE_PNG => new PngEncoder(),
            Consts::IMAGE_GIF => new GifEncoder(),
            default           => new JpegEncoder(Consts::QUALITY_JPEG),
        });
    }

    /**
     * @return ImageInterface
     */
    public function getImage()
    {
        return $this->image;
    }
}
