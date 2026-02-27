<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle;

use KioraTech\SuluS3Bundle\DependencyInjection\Compiler\ReplaceFlysystemAdapterPass;
use KioraTech\SuluS3Bundle\DependencyInjection\Compiler\ReplaceStoragePass;
use KioraTech\SuluS3Bundle\DependencyInjection\SuluS3Extension;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Sulu S3 Bundle for Garage-compatible S3 storage.
 *
 * This bundle provides S3 storage integration for Sulu CMS with support
 * for Garage and other S3-compatible storage that doesn't implement ACL operations.
 */
final class SuluS3Bundle extends AbstractBundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new ReplaceFlysystemAdapterPass());
        $container->addCompilerPass(new ReplaceStoragePass());
    }

    public function getContainerExtension(): ?ExtensionInterface
    {
        return new SuluS3Extension();
    }
}
