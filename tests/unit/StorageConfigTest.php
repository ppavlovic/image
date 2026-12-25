<?php

namespace G4\Image\Tests;

use G4\Image\StorageConfig;
use PHPUnit\Framework\TestCase;

class StorageConfigTest extends TestCase
{
    public function testGetters(): void
    {
        $config = new StorageConfig('/storage', 'src/', 'org/', 'drv/');

        $this->assertSame('/storage', $config->getStoragePath());
        $this->assertSame('src/', $config->getPathSuffixSource());
        $this->assertSame('org/', $config->getPathSuffixOriginal());
        $this->assertSame('drv/', $config->getPathSuffixDerived());
    }
}
