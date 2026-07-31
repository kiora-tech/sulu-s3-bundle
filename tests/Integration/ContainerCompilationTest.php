<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Tests\Integration;

use Aws\S3\S3Client;
use KioraTech\SuluS3Bundle\Command\CleanupCacheCommand;
use KioraTech\SuluS3Bundle\DependencyInjection\Compiler\ReplaceFlysystemAdapterPass;
use KioraTech\SuluS3Bundle\DependencyInjection\Configuration;
use KioraTech\SuluS3Bundle\Storage\GarageS3Adapter;
use KioraTech\SuluS3Bundle\Storage\StreamingFlysystemStorage;
use KioraTech\SuluS3Bundle\SuluS3Bundle;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\Visibility;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\MediaBundle\Media\Storage\FlysystemStorage;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Compiles a container the way a real application would.
 *
 * The unit tests cover each compiler pass in isolation, which cannot catch a
 * parameter name written by the extension but read differently by a pass. This
 * builds the whole chain -- extension, passes, compilation, instantiation --
 * and asserts the services that actually come out of it.
 */
final class ContainerCompilationTest extends TestCase
{
    #[Test]
    public function aProductionContainerServesMediaThroughS3(): void
    {
        $container = $this->compile('prod');

        $storage = $container->get('sulu_media.storage');
        self::assertInstanceOf(StreamingFlysystemStorage::class, $storage);
        self::assertSame('/tmp/sulu-s3-integration', $storage->getTempDir());
        self::assertSame(120, $storage->getCacheTtl());

        $adapter = $container->get(Configuration::DEFAULT_ADAPTER_SERVICE);
        self::assertInstanceOf(GarageS3Adapter::class, $adapter);
        self::assertSame(Visibility::PRIVATE, $adapter->getDefaultVisibility());
    }

    #[Test]
    public function theS3ClientIsBuiltFromTheConfiguredEndpoint(): void
    {
        // Instantiating the client proves the factory received usable
        // arguments; a missing credential would throw here.
        $container = $this->compile('prod');

        $client = $container->get(ReplaceFlysystemAdapterPass::S3_CLIENT_SERVICE);

        self::assertInstanceOf(S3Client::class, $client);
        self::assertSame('https://s3.example.com', (string) $client->getEndpoint());
        self::assertSame('garage', $client->getRegion());
    }

    #[Test]
    public function aDevelopmentContainerKeepsTheLocalStorage(): void
    {
        $container = $this->compile('dev');

        self::assertInstanceOf(FlysystemStorage::class, $container->get('sulu_media.storage'));
        self::assertNotInstanceOf(StreamingFlysystemStorage::class, $container->get('sulu_media.storage'));
        self::assertInstanceOf(
            LocalFilesystemAdapter::class,
            $container->get(Configuration::DEFAULT_ADAPTER_SERVICE),
        );
    }

    #[Test]
    public function theCleanupCommandIsWiredToTheActiveStorage(): void
    {
        $container = $this->compile('prod');

        $command = $container->get('sulu_s3.cleanup_command');

        self::assertInstanceOf(CleanupCacheCommand::class, $command);
        self::assertSame('sulu:s3:cleanup-cache', $command->getName());
    }

    /**
     * Build a container mirroring what SuluMediaBundle sets up.
     */
    private function compile(string $environment): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', $environment);
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        $bundle = new SuluS3Bundle();
        $extension = $bundle->getContainerExtension();
        self::assertNotNull($extension);
        $container->registerExtension($extension);

        $container->loadFromExtension('sulu_s3', [
            'environments' => ['prod'],
            's3' => [
                'endpoint' => 'https://s3.example.com',
                'bucket' => 'media',
                'region' => 'garage',
                'access_key' => 'key',
                'secret_key' => 'secret',
                'default_visibility' => Visibility::PRIVATE,
            ],
            'streaming' => [
                'temp_dir' => '/tmp/sulu-s3-integration',
                'cache_ttl' => 120,
            ],
            'fallback' => ['path' => '/tmp/sulu-s3-fallback'],
        ]);

        $this->registerSuluMediaServices($container);
        $bundle->build($container);

        // Public aliases so the assertions can fetch the services; a real
        // application resolves them through autowiring instead.
        $container->setAlias('sulu_s3.cleanup_command', CleanupCacheCommand::class)->setPublic(true);

        // Runs after the bundle passes, so it sees the services they registered.
        $container->addCompilerPass(
            new PublishServicesForAssertions(),
            PassConfig::TYPE_BEFORE_OPTIMIZATION,
            -100,
        );

        $container->compile();

        return $container;
    }

    private function registerSuluMediaServices(ContainerBuilder $container): void
    {
        $container->setDefinition(
            'flysystem.adapter.default.storage',
            (new Definition(LocalFilesystemAdapter::class, ['$location' => '/tmp/sulu-s3-local']))->setPublic(true),
        );

        $container->setDefinition(
            'flysystem.default.storage',
            (new Definition(Filesystem::class, [new Reference('flysystem.adapter.default.storage')]))->setPublic(true),
        );

        $container->setDefinition('sulu_media.storage', (new Definition(FlysystemStorage::class, [
            new Reference('flysystem.default.storage'),
            new Reference('flysystem.adapter.default.storage'),
            10,
            null,
        ]))->setPublic(true));
    }
}

/**
 * Makes the services registered by the bundle passes reachable from the tests.
 *
 * A real application injects them; here they have to be fetched by id.
 */
final class PublishServicesForAssertions implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        foreach ([ReplaceFlysystemAdapterPass::S3_CLIENT_SERVICE, Configuration::DEFAULT_ADAPTER_SERVICE] as $id) {
            if ($container->hasDefinition($id)) {
                $container->getDefinition($id)->setPublic(true);
            }
        }
    }
}
