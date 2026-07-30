<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Exception;

/**
 * Thrown when the bundle is configured in a way that cannot work at runtime.
 *
 * These failures are raised as early as possible (container compilation or
 * service instantiation) so that a misconfigured deployment fails fast instead
 * of silently falling back to a broken storage.
 */
final class InvalidConfigurationException extends \LogicException implements SuluS3ExceptionInterface
{
    public static function missingValue(string $option): self
    {
        return new self(\sprintf(
            'The "sulu_s3.%s" option is required but resolved to an empty value. '
            .'Check the matching environment variable or set the option explicitly.',
            $option,
        ));
    }

    public static function unknownVisibility(string $visibility): self
    {
        return new self(\sprintf(
            'Unsupported visibility "%s". Expected one of "public" or "private".',
            $visibility,
        ));
    }

    public static function missingAdapterService(string $serviceId): self
    {
        return new self(\sprintf(
            'The Flysystem adapter service "%s" does not exist, so the S3 adapter cannot be installed. '
            .'Make sure SuluMediaBundle is registered and that "sulu_s3.adapter_service" matches '
            .'"flysystem.adapter." followed by your "sulu_media.storage.flysystem_service" value.',
            $serviceId,
        ));
    }
}
