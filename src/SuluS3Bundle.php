<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle;

use KioraTech\SuluS3Bundle\DependencyInjection\Compiler\ReplaceFlysystemAdapterPass;
use KioraTech\SuluS3Bundle\DependencyInjection\Compiler\ReplaceStoragePass;
use KioraTech\SuluS3Bundle\DependencyInjection\SuluS3Extension;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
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
    /**
     * Priority of the adapter pass.
     *
     * Sulu registers its own FlysystemCompilerPass at the default priority and
     * inspects the adapter definition to decide whether media live on a local
     * disk. Ours must therefore have already replaced that definition, hence a
     * priority above zero.
     */
    private const ADAPTER_PASS_PRIORITY = 20;

    /**
     * Priority of the storage pass, right after the adapter one.
     */
    private const STORAGE_PASS_PRIORITY = 10;

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(
            new ReplaceFlysystemAdapterPass(),
            PassConfig::TYPE_BEFORE_OPTIMIZATION,
            self::ADAPTER_PASS_PRIORITY,
        );

        $container->addCompilerPass(
            new ReplaceStoragePass(),
            PassConfig::TYPE_BEFORE_OPTIMIZATION,
            self::STORAGE_PASS_PRIORITY,
        );
    }

    public function getContainerExtension(): ?ExtensionInterface
    {
        return new SuluS3Extension();
    }

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}
