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
 *
 * Every option is exposed as a container parameter so the compiler passes can
 * read them back: they run after all extensions have been loaded, and cannot
 * access the processed configuration otherwise.
 *
 * @phpstan-import-type BundleConfig from Configuration
 */
final class SuluS3Extension extends Extension
{
    public const ALIAS = 'sulu_s3';

    /**
     * Parameter holding the whole "s3" section, consumed by S3ClientFactory.
     */
    public const S3_PARAMETER = 'sulu_s3.s3';

    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();

        /** @var BundleConfig $config */
        $config = $this->processConfiguration($configuration, $configs);

        $container->setParameter('sulu_s3.enabled', $config['enabled']);
        $container->setParameter('sulu_s3.environments', $config['environments']);
        $container->setParameter('sulu_s3.adapter_service', $config['adapter_service']);

        // Whole S3 section, forwarded as-is to the client factory. Keeping it
        // in one parameter means adding an option does not require touching
        // the compiler pass.
        $container->setParameter(self::S3_PARAMETER, $config['s3']);

        // Individual parameters kept for introspection (bin/console debug:container --parameters)
        // and for applications that want to reuse a single value.
        foreach ($config['s3'] as $key => $value) {
            $container->setParameter('sulu_s3.s3.'.$key, $value);
        }

        foreach ($config['streaming'] as $key => $value) {
            $container->setParameter('sulu_s3.streaming.'.$key, $value);
        }

        foreach ($config['fallback'] as $key => $value) {
            $container->setParameter('sulu_s3.fallback.'.$key, $value);
        }

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__.'/../../config'));
        $loader->load('services.yaml');
    }

    public function getAlias(): string
    {
        return self::ALIAS;
    }
}
