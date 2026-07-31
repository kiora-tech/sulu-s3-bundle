<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\DependencyInjection\Compiler;

use Aws\S3\S3Client;
use KioraTech\SuluS3Bundle\Exception\InvalidConfigurationException;
use KioraTech\SuluS3Bundle\S3\S3ClientFactory;
use KioraTech\SuluS3Bundle\Storage\GarageS3Adapter;
use KioraTech\SuluS3Bundle\Storage\NoAclVisibilityConverter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\Visibility;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Replaces the Flysystem adapter service used by Sulu media storage.
 *
 * Based on the configuration and environment:
 * - In configured environments: GarageS3Adapter with NoAclVisibilityConverter
 * - Otherwise: LocalFilesystemAdapter as fallback (if enabled)
 *
 * The pass runs with a positive priority so the replacement happens before
 * Sulu's own FlysystemCompilerPass, which inspects the adapter definition to
 * decide whether media are stored locally.
 */
final class ReplaceFlysystemAdapterPass implements CompilerPassInterface
{
    use ReadsBundleConfiguration;

    public const S3_CLIENT_SERVICE = 'sulu_s3.s3_client';
    public const VISIBILITY_CONVERTER_SERVICE = 'sulu_s3.visibility_converter';

    public function process(ContainerBuilder $container): void
    {
        if (!$this->isBundleEnabled($container)) {
            return;
        }

        $adapterServiceId = $this->getAdapterServiceId($container);

        if ($this->shouldUseS3($container)) {
            $this->assertAdapterServiceExists($container, $adapterServiceId);
            $this->configureS3Adapter($container, $adapterServiceId);

            return;
        }

        if ($this->isFallbackEnabled($container)) {
            $this->configureFallbackAdapter($container, $adapterServiceId);
        }
    }

    /**
     * Fail loudly rather than registering an adapter nobody consumes.
     *
     * A typo in "adapter_service", or a SuluMediaBundle configured with a
     * different flysystem_service, would otherwise leave the application
     * silently writing media to the local disk in production.
     */
    private function assertAdapterServiceExists(ContainerBuilder $container, string $adapterServiceId): void
    {
        if ($container->hasDefinition($adapterServiceId) || $container->hasAlias($adapterServiceId)) {
            return;
        }

        throw InvalidConfigurationException::missingAdapterService($adapterServiceId);
    }

    /**
     * Configure the S3 adapter for Garage-compatible storage.
     */
    private function configureS3Adapter(ContainerBuilder $container, string $adapterServiceId): void
    {
        $s3Config = $this->getS3Configuration($container);

        // The client is built by a factory so that credentials are validated
        // and timeouts applied at instantiation time, not scattered here.
        $clientDefinition = (new Definition(S3Client::class))
            ->setFactory([S3ClientFactory::class, 'create'])
            ->setArguments([$s3Config]);

        $container->setDefinition(self::S3_CLIENT_SERVICE, $clientDefinition);

        $defaultVisibility = $s3Config['default_visibility'] ?? Visibility::PUBLIC;

        $visibilityDefinition = (new Definition(NoAclVisibilityConverter::class))
            ->setArguments(['$defaultVisibility' => $defaultVisibility]);

        $container->setDefinition(self::VISIBILITY_CONVERTER_SERVICE, $visibilityDefinition);

        $adapterDefinition = (new Definition(GarageS3Adapter::class))
            ->setArguments([
                '$client' => new Reference(self::S3_CLIENT_SERVICE),
                '$bucket' => $s3Config['bucket'] ?? '',
                '$prefix' => $s3Config['prefix'] ?? '',
                '$visibility' => new Reference(self::VISIBILITY_CONVERTER_SERVICE),
                '$defaultVisibility' => $defaultVisibility,
            ]);

        // An application fetching the adapter from the container -- or a bundle
        // tagging it -- must keep working across the replacement.
        if ($container->hasDefinition($adapterServiceId)) {
            $replaced = $container->getDefinition($adapterServiceId);
            $adapterDefinition->setPublic($replaced->isPublic());
            $adapterDefinition->setTags($replaced->getTags());
        }

        $container->setDefinition($adapterServiceId, $adapterDefinition);
    }

    /**
     * Configure the fallback local adapter.
     */
    private function configureFallbackAdapter(ContainerBuilder $container, string $adapterServiceId): void
    {
        // Leave an existing adapter alone: outside of the S3 environments the
        // application may legitimately define its own storage.
        if ($container->hasDefinition($adapterServiceId) || $container->hasAlias($adapterServiceId)) {
            return;
        }

        $fallbackPath = $this->getStringParameter($container, 'sulu_s3.fallback.path', null);

        if ($fallbackPath === null || $fallbackPath === '') {
            return;
        }

        $adapterDefinition = (new Definition(LocalFilesystemAdapter::class))
            ->setArguments(['$location' => $fallbackPath]);

        $container->setDefinition($adapterServiceId, $adapterDefinition);
    }
}
