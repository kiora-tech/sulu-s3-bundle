<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Tests\Storage;

use KioraTech\SuluS3Bundle\Exception\InvalidConfigurationException;
use KioraTech\SuluS3Bundle\Storage\NoAclVisibilityConverter;
use League\Flysystem\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(NoAclVisibilityConverter::class)]
final class NoAclVisibilityConverterTest extends TestCase
{
    #[Test]
    public function visibilityToAclReturnsEmptyString(): void
    {
        $converter = new NoAclVisibilityConverter();

        self::assertSame('', $converter->visibilityToAcl(Visibility::PUBLIC));
        self::assertSame('', $converter->visibilityToAcl(Visibility::PRIVATE));
    }

    #[Test]
    public function aclToVisibilityReturnsDefaultVisibility(): void
    {
        $converter = new NoAclVisibilityConverter(Visibility::PUBLIC);

        self::assertSame(Visibility::PUBLIC, $converter->aclToVisibility([]));
        self::assertSame(Visibility::PUBLIC, $converter->aclToVisibility(['some' => 'grants']));
    }

    #[Test]
    public function aclToVisibilityReturnsPrivateWhenConfigured(): void
    {
        $converter = new NoAclVisibilityConverter(Visibility::PRIVATE);

        self::assertSame(Visibility::PRIVATE, $converter->aclToVisibility([]));
    }

    #[Test]
    public function defaultForDirectoriesReturnsConfiguredVisibility(): void
    {
        $publicConverter = new NoAclVisibilityConverter(Visibility::PUBLIC);
        $privateConverter = new NoAclVisibilityConverter(Visibility::PRIVATE);

        self::assertSame(Visibility::PUBLIC, $publicConverter->defaultForDirectories());
        self::assertSame(Visibility::PRIVATE, $privateConverter->defaultForDirectories());
    }

    #[Test]
    public function getDefaultVisibilityReturnsConfiguredValue(): void
    {
        $converter = new NoAclVisibilityConverter(Visibility::PRIVATE);

        self::assertSame(Visibility::PRIVATE, $converter->getDefaultVisibility());
    }

    #[Test]
    public function defaultVisibilityIsPublic(): void
    {
        $converter = new NoAclVisibilityConverter();

        self::assertSame(Visibility::PUBLIC, $converter->getDefaultVisibility());
    }

    #[Test]
    public function anUnsupportedVisibilityIsRejectedAtConstruction(): void
    {
        // "public-read" is a valid S3 ACL but not a Flysystem visibility;
        // accepting it would silently report a visibility Flysystem cannot map.
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('public-read');

        new NoAclVisibilityConverter('public-read');
    }
}
