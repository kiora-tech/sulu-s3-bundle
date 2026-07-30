<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Storage;

use Aws\S3\S3ClientInterface;
use KioraTech\SuluS3Bundle\S3\S3ClientFactory;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\AwsS3V3\VisibilityConverter;
use League\Flysystem\FileAttributes;
use League\Flysystem\Visibility;
use League\MimeTypeDetection\MimeTypeDetector;

/**
 * Custom S3 adapter for Garage that doesn't use ACL operations.
 *
 * Garage (and some other S3-compatible storage like MinIO without ACL enabled)
 * doesn't implement GetObjectAcl/PutObjectAcl, which causes errors when
 * copying/moving files or when Sulu asks for a file visibility. This adapter
 * short-circuits both operations without calling the S3 ACL APIs, and filters
 * every ACL-related option out of the requests it forwards to S3.
 *
 * @see https://garagehq.deuxfleurs.fr/
 * @see S3ClientFactory
 */
final class GarageS3Adapter extends AwsS3V3Adapter
{
    private readonly string $defaultVisibility;

    /**
     * @param array<string, mixed> $options Default options merged into every request
     */
    public function __construct(
        S3ClientInterface $client,
        string $bucket,
        string $prefix = '',
        ?VisibilityConverter $visibility = null,
        string $defaultVisibility = Visibility::PUBLIC,
        ?MimeTypeDetector $mimeTypeDetector = null,
        array $options = [],
        bool $streamReads = true,
    ) {
        $visibility ??= new NoAclVisibilityConverter($defaultVisibility);

        parent::__construct(
            $client,
            $bucket,
            $prefix,
            $visibility,
            $mimeTypeDetector,
            $options,
            $streamReads,
            self::forwardedOptionsWithoutAcl(),
        );

        // NoAclVisibilityConverter validates the value, so reuse it as the
        // single source of truth when one was injected.
        $this->defaultVisibility = $visibility instanceof NoAclVisibilityConverter
            ? $visibility->getDefaultVisibility()
            : $defaultVisibility;
    }

    /**
     * Override visibility() to avoid calling GetObjectAcl.
     *
     * Garage doesn't support GetObjectAcl, so we return a fixed visibility
     * based on the configured default (typically public for media files).
     */
    public function visibility(string $path): FileAttributes
    {
        return new FileAttributes($path, null, $this->defaultVisibility);
    }

    /**
     * Override setVisibility() to avoid calling PutObjectAcl.
     *
     * The parent implementation issues a PutObjectAcl command, which fails with
     * a 501 on Garage. Objects inherit the bucket policy instead, so a
     * per-object visibility change is a no-op rather than an error: throwing
     * here would break Sulu media uploads, which set a visibility on write.
     */
    public function setVisibility(string $path, string $visibility): void
    {
        // Intentionally left blank: visibility is driven by the bucket policy.
    }

    /**
     * Get the visibility reported for every object served by this adapter.
     */
    public function getDefaultVisibility(): string
    {
        return $this->defaultVisibility;
    }

    /**
     * The parent's forwarded options, minus every ACL-related one.
     *
     * This keeps the options from becoming request parameters in the first
     * place. It complements -- but does not replace -- the client middleware,
     * which is what actually guarantees the headers are never sent: this
     * constructor argument only exists from flysystem-aws-s3-v3 3.5 onwards.
     *
     * @return list<string>
     */
    private static function forwardedOptionsWithoutAcl(): array
    {
        return array_values(
            array_diff(parent::AVAILABLE_OPTIONS, S3ClientFactory::ACL_PARAMETERS),
        );
    }
}
