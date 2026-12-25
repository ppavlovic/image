<?php

namespace G4\Image\Tests;

use G4\Image\Consts;
use G4\Image\StorageConfig;
use G4\Image\Url;
use PHPUnit\Framework\TestCase;

class UrlTest extends TestCase
{
    private const HOST = 'https://img.example.com';

    private string $hash;

    private Url $url;

    protected function setUp(): void
    {
        $this->hash = md5('abcdefghijkl' . Consts::PHOTOS_SALT);
        $this->url = new Url(
            new StorageConfig('/storage', 'src/', 'org/', 'drv/'),
            self::HOST,
            'abcdefghijkl',
            Consts::IMAGE_PNG
        );
    }

    public function testSourceAndOriginalUrl(): void
    {
        $this->assertSame(self::HOST, $this->url->getHostname());
        $this->assertSame(self::HOST . "/src/abc/def/ghi/abcdefghijkl.{$this->hash}.png", $this->url->getSourceUrl());
        $this->assertSame(self::HOST . "/org/abc/def/ghi/abcdefghijkl.{$this->hash}.png", $this->url->getOriginalUrl());
    }

    public function testDerivedUrlHidesHashOnlyForPrivatePhoto(): void
    {
        $plain  = self::HOST . '/drv/abc/def/ghi/abcdefghijkl_drv2.png';
        $hashed = self::HOST . "/drv/abc/def/ghi/abcdefghijkl.{$this->hash}_drv2.png";

        $this->assertSame($hashed, $this->url->getDerivedUrl(2));
        $this->assertSame($plain, $this->url->getDerivedUrl(2, true));
        $this->assertSame($hashed, $this->url->getDerivedUrl(2, true, true));
    }

    public function testDerivativesUrls(): void
    {
        $urls = $this->url->getDerivativesUrls(
            [1 => 'SMALL', 2 => 'LARGE'],
            ['large', Consts::NAME_ORIGINAL, Consts::NAME_SOURCE],
            1234
        );

        $this->assertSame([
            'large'               => $this->url->getDerivedUrl(2) . '?1234',
            Consts::NAME_ORIGINAL => $this->url->getOriginalUrl(),
            Consts::NAME_SOURCE   => $this->url->getSourceUrl(),
        ], $urls);
    }

    public function testDerivativesUrlsWithoutRequiredSizes(): void
    {
        $this->assertSame([], $this->url->getDerivativesUrls());
    }
}
