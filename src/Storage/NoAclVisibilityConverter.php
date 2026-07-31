<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Storage;

use KioraTech\SuluS3Bundle\Exception\InvalidConfigurationException;
use League\Flysystem\AwsS3V3\VisibilityConverter;
use League\Flysystem\Visibility;

/**
 * A VisibilityConverter that doesn't use S3 ACL operations.
 *
 * This is required for S3-compatible storage like Garage or MinIO (without ACL)
 * that doesn't support GetObjectAcl/PutObjectAcl operations.
 *
 * All files are treated with the configured default visibility
 * (typically public for media files that need to be served).
 *
 * Returning an empty ACL is not enough on its own: the AWS SDK serialises it
 * into an empty "x-amz-acl" header. The bundle also installs an ACL-stripping
 * middleware on the S3 client so that no ACL header is ever sent.
 *
 * @see \KioraTech\SuluS3Bundle\S3\S3ClientFactory::appendAclStrippingMiddleware()
 */
final class NoAclVisibilityConverter implements VisibilityConverter
{
    private const SUPPORTED_VISIBILITIES = [Visibility::PUBLIC, Visibility::PRIVATE];

    private readonly string $defaultVisibility;

    public function __construct(string $defaultVisibility = Visibility::PUBLIC)
    {
        if (!\in_array($defaultVisibility, self::SUPPORTED_VISIBILITIES, true)) {
            throw InvalidConfigurationException::unknownVisibility($defaultVisibility);
        }

        $this->defaultVisibility = $defaultVisibility;
    }

    /**
     * Convert visibility to ACL string.
     *
     * Returns an empty string to not set any ACL.
     * The storage will use bucket default permissions.
     */
    public function visibilityToAcl(string $visibility): string
    {
        return '';
    }

    /**
     * Convert ACL grants to visibility.
     *
     * Always returns the default visibility without checking ACL,
     * since Garage/MinIO without ACL support don't provide grant information.
     *
     * @param array<array-key, mixed> $grants
     */
    public function aclToVisibility(array $grants): string
    {
        return $this->defaultVisibility;
    }

    /**
     * Get the default visibility for directories.
     */
    public function defaultForDirectories(): string
    {
        return $this->defaultVisibility;
    }

    /**
     * Get the configured default visibility.
     */
    public function getDefaultVisibility(): string
    {
        return $this->defaultVisibility;
    }
}
