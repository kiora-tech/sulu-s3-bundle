<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Tests\DependencyInjection\Compiler;

use KioraTech\SuluS3Bundle\DependencyInjection\Compiler\ReplaceStoragePass;
use KioraTech\SuluS3Bundle\Storage\StreamingFlysystemStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\MediaBundle\Media\Storage\FlysystemStorage;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(ReplaceStoragePass::class)]
final class ReplaceStoragePassTest extends TestCase
{
    #[Test]
    public function itSwapsTheStorageInAConfiguredEnvironment(): void
    {
        $container = $this->createContainer('prod');

        (new ReplaceStoragePass())->process($container);

        $definition = $container->getDefinition(ReplaceStoragePass::STORAGE_SERVICE);
        self::assertSame(StreamingFlysystemStorage::class, $definition->getClass());
    }

    #[Test]
    public function theStreamingOptionsArePassedToTheStorage(): void
    {
        $container = $this->createContainer('prod');

        (new ReplaceStoragePass())->process($container);

        $arguments = $container->getDefinition(ReplaceStoragePass::STORAGE_SERVICE)->getArguments();
        self::assertSame('/tmp/media-cache', $arguments['$tempDir']);
        self::assertSame(7200, $arguments['$cacheTtl']);
        self::assertSame(0o700, $arguments['$dirPermissions']);
        self::assertSame(0o600, $arguments['$filePermissions']);
    }

    #[Test]
    public function theOriginalArgumentsAreLeftUntouched(): void
    {
        // Sulu's own compiler pass later writes to argument 3; clobbering the
        // positional arguments here would break it.
        $container = $this->createContainer('prod');

        (new ReplaceStoragePass())->process($container);

        $arguments = $container->getDefinition(ReplaceStoragePass::STORAGE_SERVICE)->getArguments();
        self::assertEquals(new Reference('flysystem.default'), $arguments[0]);
        self::assertSame(10, $arguments[2]);
        self::assertNull($arguments[3]);
    }

    #[Test]
    public function aLoggerIsWiredWhenAvailable(): void
    {
        $container = $this->createContainer('prod');

        (new ReplaceStoragePass())->process($container);

        $definition = $container->getDefinition(ReplaceStoragePass::STORAGE_SERVICE);
        self::assertArrayHasKey('$logger', $definition->getArguments());
        self::assertArrayHasKey('monolog.logger', $definition->getTags());
    }

    #[Test]
    public function itDoesNothingOutsideTheS3Environments(): void
    {
        $container = $this->createContainer('dev');

        (new ReplaceStoragePass())->process($container);

        self::assertSame(
            FlysystemStorage::class,
            $container->getDefinition(ReplaceStoragePass::STORAGE_SERVICE)->getClass(),
        );
    }

    #[Test]
    public function itDoesNothingWhenStreamingIsDisabled(): void
    {
        $container = $this->createContainer('prod');
        $container->setParameter('sulu_s3.streaming.enabled', false);

        (new ReplaceStoragePass())->process($container);

        self::assertSame(
            FlysystemStorage::class,
            $container->getDefinition(ReplaceStoragePass::STORAGE_SERVICE)->getClass(),
        );
    }

    #[Test]
    public function itDoesNothingWhenTheBundleIsDisabled(): void
    {
        $container = $this->createContainer('prod');
        $container->setParameter('sulu_s3.enabled', false);

        (new ReplaceStoragePass())->process($container);

        self::assertSame(
            FlysystemStorage::class,
            $container->getDefinition(ReplaceStoragePass::STORAGE_SERVICE)->getClass(),
        );
    }

    #[Test]
    public function anUnrelatedCustomStorageIsPreserved(): void
    {
        $container = $this->createContainer('prod');
        $container->getDefinition(ReplaceStoragePass::STORAGE_SERVICE)->setClass(\stdClass::class);

        (new ReplaceStoragePass())->process($container);

        self::assertSame(\stdClass::class, $container->getDefinition(ReplaceStoragePass::STORAGE_SERVICE)->getClass());
    }

    #[Test]
    public function itSurvivesAMissingStorageService(): void
    {
        $container = $this->createContainer('prod');
        $container->removeDefinition(ReplaceStoragePass::STORAGE_SERVICE);

        (new ReplaceStoragePass())->process($container);

        self::assertFalse($container->hasDefinition(ReplaceStoragePass::STORAGE_SERVICE));
    }

    #[Test]
    public function itSurvivesAContainerWhereTheExtensionNeverRan(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'prod');

        (new ReplaceStoragePass())->process($container);

        self::assertFalse($container->hasDefinition(ReplaceStoragePass::STORAGE_SERVICE));
    }

    private function createContainer(string $environment): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', $environment);
        $container->setParameter('sulu_s3.enabled', true);
        $container->setParameter('sulu_s3.environments', ['prod', 'stage']);
        $container->setParameter('sulu_s3.streaming.enabled', true);
        $container->setParameter('sulu_s3.streaming.temp_dir', '/tmp/media-cache');
        $container->setParameter('sulu_s3.streaming.cache_ttl', 7200);
        $container->setParameter('sulu_s3.streaming.dir_permissions', 0o700);
        $container->setParameter('sulu_s3.streaming.file_permissions', 0o600);

        $container->setDefinition(ReplaceStoragePass::STORAGE_SERVICE, new Definition(FlysystemStorage::class, [
            new Reference('flysystem.default'),
            new Reference('flysystem.adapter.default.storage'),
            10,
            null,
        ]));

        return $container;
    }
}
