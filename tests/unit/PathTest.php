<?php

namespace G4\Image\Tests;

use G4\Image\Consts;
use G4\Image\Path;
use G4\Image\StorageConfig;
use PHPUnit\Framework\TestCase;

class PathTest extends TestCase
{
    private const PHOTO_ID = 'abc-def-ghi-jkl';

    private string $hash;

    private Path $path;

    protected function setUp(): void
    {
        $this->hash = md5(self::PHOTO_ID . Consts::PHOTOS_SALT);
        $this->path = new Path(new StorageConfig('/storage', 'src/', 'org/', 'drv/'), self::PHOTO_ID, Consts::IMAGE_JPEG);
    }

    public function testFilenames(): void
    {
        $this->assertSame($this->hash, $this->path->getFileHash());
        $this->assertSame('abc-def-ghi-jkl_drv3.jpg', $this->path->getDerivedFilename(3));
        $this->assertSame("abc-def-ghi-jkl.{$this->hash}_drv3.jpg", $this->path->getDerivedHashedFilename(3));
        $this->assertSame("abc-def-ghi-jkl.{$this->hash}.jpg", $this->path->getOriginalFilename());
    }

    public function testPaths(): void
    {
        $this->assertSame('abc/def/ghi/', $this->path->getImagePathSuffix());
        $this->assertSame("/storage/src/abc/def/ghi/abc-def-ghi-jkl.{$this->hash}.jpg", $this->path->getSourcePath());
        $this->assertSame("/storage/org/abc/def/ghi/abc-def-ghi-jkl.{$this->hash}.jpg", $this->path->getOriginalPath());
        $this->assertSame('/storage/drv/abc/def/ghi/abc-def-ghi-jkl_drv3.jpg', $this->path->getDerivedPath(3));
        $this->assertSame("/storage/drv/abc/def/ghi/abc-def-ghi-jkl.{$this->hash}_drv3.jpg", $this->path->getHashedPath(3));
    }

    public function testFilenameRequiresPhotoIdAndMimeType(): void
    {
        $this->expectExceptionMessage('Required fields are missing');
        (new Path())->getOriginalFilename();
    }
}
