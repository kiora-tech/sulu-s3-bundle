<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Tests\DependencyInjection\Compiler;

use KioraTech\SuluS3Bundle\DependencyInjection\Compiler\ReplaceFlysystemAdapterPass;
use KioraTech\SuluS3Bundle\DependencyInjection\Configuration;
use KioraTech\SuluS3Bundle\DependencyInjection\SuluS3Extension;
use KioraTech\SuluS3Bundle\Exception\InvalidConfigurationException;
use KioraTech\SuluS3Bundle\S3\S3ClientFactory;
use KioraTech\SuluS3Bundle\Storage\GarageS3Adapter;
use KioraTech\SuluS3Bundle\Storage\NoAclVisibilityConverter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

#[CoversClass(ReplaceFlysystemAdapterPass::class)]
final class ReplaceFlysystemAdapterPassTest extends TestCase
{
    private const ADAPTER_SERVICE = Configuration::DEFAULT_ADAPTER_SERVICE;

    #[Test]
    public function itInstallsTheS3AdapterInAConfiguredEnvironment(): void
    {
        $container = $this->createContainer('prod');
        $container->setDefinition(self::ADAPTER_SERVICE, new Definition(LocalFilesystemAdapter::class));

        (new ReplaceFlysystemAdapterPass())->process($container);

        $adapter = $container->getDefinition(self::ADAPTER_SERVICE);
        self::assertSame(GarageS3Adapter::class, $adapter->getClass());
        self::assertSame('media-bucket', $adapter->getArgument('$bucket'));
        self::assertSame('media/', $adapter->getArgument('$prefix'));
    }

    #[Test]
    public function theS3ClientIsBuiltThroughTheValidatingFactory(): void
    {
        $container = $this->createContainer('prod');
        $container->setDefinition(self::ADAPTER_SERVICE, new Definition(LocalFilesystemAdapter::class));

        (new ReplaceFlysystemAdapterPass())->process($container);

        $client = $container->getDefinition(ReplaceFlysystemAdapterPass::S3_CLIENT_SERVICE);
        self::assertSame([S3ClientFactory::class, 'create'], $client->getFactory());

        $clientConfig = $client->getArgument(0);
        self::assertIsArray($clientConfig);
        self::assertSame('https://s3.example.com', $clientConfig['endpoint']);
    }

    #[Test]
    public function theConfiguredVisibilityIsPropagatedToTheConverter(): void
    {
        $container = $this->createContainer('prod', ['default_visibility' => Visibility::PRIVATE]);
        $container->setDefinition(self::ADAPTER_SERVICE, new Definition(LocalFilesystemAdapter::class));

        (new ReplaceFlysystemAdapterPass())->process($container);

        $converter = $container->getDefinition(ReplaceFlysystemAdapterPass::VISIBILITY_CONVERTER_SERVICE);
        self::assertSame(NoAclVisibilityConverter::class, $converter->getClass());
        self::assertSame(Visibility::PRIVATE, $converter->getArgument('$defaultVisibility'));
    }

    #[Test]
    public function itFailsLoudlyWhenTheAdapterServiceIsMissing(): void
    {
        // Silently registering an unused adapter would send production media to
        // the local disk without any warning.
        $container = $this->createContainer('prod');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(self::ADAPTER_SERVICE);

        (new ReplaceFlysystemAdapterPass())->process($container);
    }

    #[Test]
    public function itHonoursACustomAdapterServiceName(): void
    {
        $container = $this->createContainer('prod');
        $container->setParameter('sulu_s3.adapter_service', 'flysystem.adapter.media');
        $container->setDefinition('flysystem.adapter.media', new Definition(LocalFilesystemAdapter::class));

        (new ReplaceFlysystemAdapterPass())->process($container);

        self::assertSame(GarageS3Adapter::class, $container->getDefinition('flysystem.adapter.media')->getClass());
    }

    #[Test]
    public function itDoesNothingWhenTheBundleIsDisabled(): void
    {
        $container = $this->createContainer('prod');
        $container->setParameter('sulu_s3.enabled', false);

        (new ReplaceFlysystemAdapterPass())->process($container);

        self::assertFalse($container->hasDefinition(self::ADAPTER_SERVICE));
        self::assertFalse($container->hasDefinition(ReplaceFlysystemAdapterPass::S3_CLIENT_SERVICE));
    }

    #[Test]
    public function itFallsBackToLocalStorageOutsideTheS3Environments(): void
    {
        $container = $this->createContainer('dev');

        (new ReplaceFlysystemAdapterPass())->process($container);

        $adapter = $container->getDefinition(self::ADAPTER_SERVICE);
        self::assertSame(LocalFilesystemAdapter::class, $adapter->getClass());
        self::assertSame('/var/storage', $adapter->getArgument('$location'));
    }

    #[Test]
    public function theFallbackNeverOverwritesAnExistingAdapter(): void
    {
        // Outside the S3 environments the application may legitimately define
        // its own storage; discarding it would be surprising.
        $container = $this->createContainer('dev');
        $container->setDefinition(self::ADAPTER_SERVICE, new Definition(LocalFilesystemAdapter::class, ['/custom']));

        (new ReplaceFlysystemAdapterPass())->process($container);

        self::assertSame('/custom', $container->getDefinition(self::ADAPTER_SERVICE)->getArgument(0));
    }

    #[Test]
    public function noAdapterIsRegisteredWhenTheFallbackIsDisabled(): void
    {
        $container = $this->createContainer('dev');
        $container->setParameter('sulu_s3.fallback.enabled', false);

        (new ReplaceFlysystemAdapterPass())->process($container);

        self::assertFalse($container->hasDefinition(self::ADAPTER_SERVICE));
    }

    #[Test]
    public function itSurvivesAContainerWhereTheExtensionNeverRan(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'prod');

        (new ReplaceFlysystemAdapterPass())->process($container);

        self::assertFalse($container->hasDefinition(self::ADAPTER_SERVICE));
    }

    /**
     * @param array<string, mixed> $s3Overrides
     */
    private function createContainer(string $environment, array $s3Overrides = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', $environment);
        $container->setParameter('sulu_s3.enabled', true);
        $container->setParameter('sulu_s3.environments', ['prod', 'stage']);
        $container->setParameter('sulu_s3.adapter_service', self::ADAPTER_SERVICE);
        $container->setParameter('sulu_s3.fallback.enabled', true);
        $container->setParameter('sulu_s3.fallback.path', '/var/storage');
        $container->setParameter(SuluS3Extension::S3_PARAMETER, array_merge([
            'endpoint' => 'https://s3.example.com',
            'bucket' => 'media-bucket',
            'region' => 'garage',
            'access_key' => 'key',
            'secret_key' => 'secret',
            'prefix' => 'media/',
            'use_path_style_endpoint' => true,
            'version' => 'latest',
            'default_visibility' => Visibility::PUBLIC,
            'strip_acl' => true,
        ], $s3Overrides));

        return $container;
    }
}
