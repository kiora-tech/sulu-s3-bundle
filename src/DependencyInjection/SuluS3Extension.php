<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * Extension for Sulu S3 Bundle.
 *
 * Loads configuration and registers services for S3 storage integration.
 */
final class SuluS3Extension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        // Store configuration as container parameters
        $container->setParameter('sulu_s3.enabled', $config['enabled']);
        $container->setParameter('sulu_s3.environments', $config['environments']);

        // S3 configuration
        $container->setParameter('sulu_s3.s3.endpoint', $config['s3']['endpoint']);
        $container->setParameter('sulu_s3.s3.bucket', $config['s3']['bucket']);
        $container->setParameter('sulu_s3.s3.region', $config['s3']['region']);
        $container->setParameter('sulu_s3.s3.access_key', $config['s3']['access_key']);
        $container->setParameter('sulu_s3.s3.secret_key', $config['s3']['secret_key']);
        $container->setParameter('sulu_s3.s3.use_path_style_endpoint', $config['s3']['use_path_style_endpoint']);
        $container->setParameter('sulu_s3.s3.prefix', $config['s3']['prefix']);
        $container->setParameter('sulu_s3.s3.version', $config['s3']['version']);

        // Streaming configuration
        $container->setParameter('sulu_s3.streaming.enabled', $config['streaming']['enabled']);
        $container->setParameter('sulu_s3.streaming.temp_dir', $config['streaming']['temp_dir']);
        $container->setParameter('sulu_s3.streaming.cache_ttl', $config['streaming']['cache_ttl']);

        // Fallback configuration
        $container->setParameter('sulu_s3.fallback.enabled', $config['fallback']['enabled']);
        $container->setParameter('sulu_s3.fallback.path', $config['fallback']['path']);

        // Load services
        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../../config'));
        $loader->load('services.yaml');
    }

    public function getAlias(): string
    {
        return 'sulu_s3';
    }
}
