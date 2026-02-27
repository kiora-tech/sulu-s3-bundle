<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Storage;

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
 */
final class NoAclVisibilityConverter implements VisibilityConverter
{
    public function __construct(
        private readonly string $defaultVisibility = Visibility::PUBLIC,
    ) {
    }

    /**
     * Convert visibility to ACL string.
     *
     * Returns empty string to not set any ACL.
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
