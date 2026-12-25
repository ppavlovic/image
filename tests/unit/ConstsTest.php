<?php

namespace G4\Image\Tests;

use G4\Image\Consts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConstsTest extends TestCase
{
    public static function extensions(): array
    {
        return [
            ['image/jpeg', 'jpg'],
            ['image/png', 'png'],
            ['image/gif', 'gif'],
            ['image/webp', null],
        ];
    }

    #[DataProvider('extensions')]
    public function testGetFileExtensionByType(string $mimeType, ?string $expected): void
    {
        $this->assertSame($expected, Consts::getFileExtensionByType($mimeType));
    }

    public function testFormatDerivativesSuffix(): void
    {
        $this->assertSame('_drv7', Consts::formatDerivativesSuffix(7));
    }

    public function testAllowedTypesAndHeaders(): void
    {
        $this->assertEqualsCanonicalizing(['image/gif', 'image/png', 'image/jpeg'], Consts::getAllowedFileTypes());
        $this->assertEqualsCanonicalizing(
            ['data:image/jpeg;base64,', 'data:image/png;base64,', 'data:image/gif;base64,'],
            Consts::getAllowedHeaders()
        );
    }
}
