<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Storage;

use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\FileAttributes;
use League\Flysystem\Visibility;

/**
 * Custom S3 adapter for Garage that doesn't use ACL operations.
 *
 * Garage (and some other S3-compatible storage like MinIO without ACL enabled)
 * doesn't implement GetObjectAcl/PutObjectAcl, which causes errors when
 * copying/moving files. This adapter returns a fixed visibility without
 * calling S3 ACL APIs.
 *
 * @see https://garagehq.deuxfleurs.fr/
 */
final class GarageS3Adapter extends AwsS3V3Adapter
{
    public function __construct(
        \Aws\S3\S3Client $client,
        string $bucket,
        string $prefix = '',
        ?NoAclVisibilityConverter $visibility = null,
        private readonly string $defaultVisibility = Visibility::PUBLIC,
    ) {
        parent::__construct(
            $client,
            $bucket,
            $prefix,
            $visibility ?? new NoAclVisibilityConverter($this->defaultVisibility),
        );
    }

    /**
     * Override visibility() to avoid calling GetObjectAcl.
     *
     * Garage doesn't support GetObjectAcl, so we return a fixed visibility
     * based on the configured default (typically public-read for media files).
     */
    public function visibility(string $path): FileAttributes
    {
        return new FileAttributes($path, null, $this->defaultVisibility);
    }
}
