<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\DependencyInjection\Compiler;

use KioraTech\SuluS3Bundle\Storage\StreamingFlysystemStorage;
use Sulu\Bundle\MediaBundle\Media\Storage\FlysystemStorage;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;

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
 * - The storage service exists and still is a plain Sulu FlysystemStorage
 */
final class ReplaceStoragePass implements CompilerPassInterface
{
    use ReadsBundleConfiguration;

    public const STORAGE_SERVICE = 'sulu_media.storage';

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
        return $this->isBundleEnabled($container)
            && $this->isStreamingEnabled($container)
            && $this->shouldUseS3($container);
    }

    /**
     * Replace the storage definition with StreamingFlysystemStorage.
     */
    private function replaceStorageDefinition(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(self::STORAGE_SERVICE)) {
            return;
        }

        $storageDefinition = $container->getDefinition(self::STORAGE_SERVICE);
        $currentClass = $storageDefinition->getClass();

        // Another bundle -- or the application itself -- already swapped the
        // storage. Overwriting it here would silently discard that decision.
        if ($currentClass !== null
            && $currentClass !== FlysystemStorage::class
            && !is_subclass_of($currentClass, FlysystemStorage::class)
        ) {
            return;
        }

        if ($currentClass === StreamingFlysystemStorage::class) {
            return;
        }

        $storageDefinition->setClass(StreamingFlysystemStorage::class);

        $arguments = $storageDefinition->getArguments();
        $arguments['$tempDir'] = $this->getStringParameter($container, 'sulu_s3.streaming.temp_dir', null);
        $arguments['$cacheTtl'] = $this->getIntParameter($container, 'sulu_s3.streaming.cache_ttl', 3600);
        $arguments['$dirPermissions'] = $this->getIntParameter($container, 'sulu_s3.streaming.dir_permissions', 0o700);
        $arguments['$filePermissions'] = $this->getIntParameter($container, 'sulu_s3.streaming.file_permissions', 0o600);

        // Resolved to null when no logger is registered, so the bundle stays
        // usable in a bare container.
        $arguments['$logger'] = new Reference(
            'logger',
            ContainerInterface::NULL_ON_INVALID_REFERENCE,
        );

        $storageDefinition->setArguments($arguments);

        // Routes the storage logs to their own channel when Monolog is
        // installed; ignored otherwise.
        $storageDefinition->addTag('monolog.logger', ['channel' => 'sulu_s3']);
    }
}
