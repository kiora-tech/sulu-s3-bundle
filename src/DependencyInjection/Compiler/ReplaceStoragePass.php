<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\DependencyInjection\Compiler;

use KioraTech\SuluS3Bundle\Storage\StreamingFlysystemStorage;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Replaces the Sulu FlysystemStorage with StreamingFlysystemStorage.
 *
 * This is necessary because Garage S3 (and similar private S3 setups) doesn't
 * support anonymous access, so we can't use public URL redirects. Instead, we
 * always stream files via PHP using StreamingFlysystemStorage.
 *
 * The replacement only happens when:
 * - The bundle is enabled
 * - The current environment is in the configured S3 environments
 * - Streaming mode is enabled
 */
final class ReplaceStoragePass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$this->shouldReplaceStorage($container)) {
            return;
        }

        $this->replaceStorageDefinition($container);
    }

    /**
     * Determine if storage should be replaced.
     */
    private function shouldReplaceStorage(ContainerBuilder $container): bool
    {
        // Check if bundle is enabled
        if (!$container->hasParameter('sulu_s3.enabled')) {
            return false;
        }

        if (!(bool) $container->getParameter('sulu_s3.enabled')) {
            return false;
        }

        // Check if streaming is enabled
        if (!$container->hasParameter('sulu_s3.streaming.enabled')) {
            return false;
        }

        if (!(bool) $container->getParameter('sulu_s3.streaming.enabled')) {
            return false;
        }

        // Check if current environment is in the S3 environments list
        /** @var string $currentEnv */
        $currentEnv = $container->getParameter('kernel.environment');

        /** @var array<int, string> $s3Environments */
        $s3Environments = $container->hasParameter('sulu_s3.environments')
            ? $container->getParameter('sulu_s3.environments')
            : ['prod', 'stage'];

        return \in_array($currentEnv, $s3Environments, true);
    }

    /**
     * Replace the storage definition with StreamingFlysystemStorage.
     */
    private function replaceStorageDefinition(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('sulu_media.storage')) {
            return;
        }

        $storageDefinition = $container->getDefinition('sulu_media.storage');
        $storageDefinition->setClass(StreamingFlysystemStorage::class);

        // Get streaming configuration
        /** @var string|null $tempDir */
        $tempDir = $container->hasParameter('sulu_s3.streaming.temp_dir')
            ? $container->getParameter('sulu_s3.streaming.temp_dir')
            : null;

        /** @var int $cacheTtl */
        $cacheTtl = $container->hasParameter('sulu_s3.streaming.cache_ttl')
            ? (int) $container->getParameter('sulu_s3.streaming.cache_ttl')
            : 3600;

        // Add additional arguments for streaming configuration
        $arguments = $storageDefinition->getArguments();
        $arguments['$tempDir'] = $tempDir;
        $arguments['$cacheTtl'] = $cacheTtl;

        $storageDefinition->setArguments($arguments);
    }
}
