<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\DependencyInjection\Compiler;

use Aws\S3\S3Client;
use KioraTech\SuluS3Bundle\Storage\GarageS3Adapter;
use KioraTech\SuluS3Bundle\Storage\NoAclVisibilityConverter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Creates the flysystem adapter service for Sulu media storage.
 *
 * Based on the configuration and environment:
 * - In configured environments with S3: Uses GarageS3Adapter with NoAclVisibilityConverter
 * - Otherwise: Uses LocalFilesystemAdapter as fallback (if enabled)
 *
 * This compiler pass runs after the container is built to replace the default
 * Flysystem adapter with our custom S3-compatible adapter that works with Garage.
 */
final class ReplaceFlysystemAdapterPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        // Check if bundle is enabled
        if (!$this->isEnabled($container)) {
            return;
        }

        $currentEnv = $this->getCurrentEnvironment($container);
        $s3Environments = $this->getS3Environments($container);
        $shouldUseS3 = \in_array($currentEnv, $s3Environments, true);

        if ($shouldUseS3) {
            $this->configureS3Adapter($container);
        } elseif ($this->isFallbackEnabled($container)) {
            $this->configureFallbackAdapter($container);
        }
    }

    /**
     * Check if the bundle is enabled.
     */
    private function isEnabled(ContainerBuilder $container): bool
    {
        if (!$container->hasParameter('sulu_s3.enabled')) {
            return false;
        }

        return (bool) $container->getParameter('sulu_s3.enabled');
    }

    /**
     * Get the current Symfony environment.
     */
    private function getCurrentEnvironment(ContainerBuilder $container): string
    {
        /** @var string $env */
        $env = $container->getParameter('kernel.environment');

        return $env;
    }

    /**
     * Get the list of environments where S3 should be used.
     *
     * @return array<int, string>
     */
    private function getS3Environments(ContainerBuilder $container): array
    {
        if (!$container->hasParameter('sulu_s3.environments')) {
            return ['prod', 'stage'];
        }

        /** @var array<int, string> $environments */
        $environments = $container->getParameter('sulu_s3.environments');

        return $environments;
    }

    /**
     * Check if fallback to local storage is enabled.
     */
    private function isFallbackEnabled(ContainerBuilder $container): bool
    {
        if (!$container->hasParameter('sulu_s3.fallback.enabled')) {
            return true;
        }

        return (bool) $container->getParameter('sulu_s3.fallback.enabled');
    }

    /**
     * Configure the S3 adapter for Garage-compatible storage.
     */
    private function configureS3Adapter(ContainerBuilder $container): void
    {
        // Create S3 client definition
        $s3ClientDefinition = new Definition(S3Client::class);
        $s3ClientDefinition->setArguments([
            [
                'version' => $container->getParameter('sulu_s3.s3.version'),
                'region' => $container->getParameter('sulu_s3.s3.region'),
                'endpoint' => $container->getParameter('sulu_s3.s3.endpoint'),
                'use_path_style_endpoint' => $container->getParameter('sulu_s3.s3.use_path_style_endpoint'),
                'credentials' => [
                    'key' => $container->getParameter('sulu_s3.s3.access_key'),
                    'secret' => $container->getParameter('sulu_s3.s3.secret_key'),
                ],
            ],
        ]);
        $container->setDefinition('sulu_s3.s3_client', $s3ClientDefinition);

        // Create visibility converter definition
        $visibilityConverterDefinition = new Definition(NoAclVisibilityConverter::class);
        $container->setDefinition('sulu_s3.visibility_converter', $visibilityConverterDefinition);

        // Create Garage S3 adapter definition
        $adapterDefinition = new Definition(GarageS3Adapter::class);
        $adapterDefinition->setArguments([
            '$client' => new Reference('sulu_s3.s3_client'),
            '$bucket' => $container->getParameter('sulu_s3.s3.bucket'),
            '$prefix' => $container->getParameter('sulu_s3.s3.prefix'),
            '$visibility' => new Reference('sulu_s3.visibility_converter'),
        ]);

        $container->setDefinition('flysystem.adapter.default.storage', $adapterDefinition);
    }

    /**
     * Configure the fallback local adapter.
     */
    private function configureFallbackAdapter(ContainerBuilder $container): void
    {
        /** @var string $fallbackPath */
        $fallbackPath = $container->getParameter('sulu_s3.fallback.path');

        $adapterDefinition = new Definition(LocalFilesystemAdapter::class);
        $adapterDefinition->setArguments([
            '$location' => $fallbackPath,
        ]);

        $container->setDefinition('flysystem.adapter.default.storage', $adapterDefinition);
    }
}
