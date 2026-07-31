<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Exception;

/**
 * Thrown when a remote file cannot be materialised in the local cache directory.
 *
 * The remote path is kept out of the exception message on purpose only when it
 * is unknown; otherwise it is included because it is required to diagnose
 * storage issues and it never contains credentials.
 */
final class UnableToCacheFile extends \RuntimeException implements SuluS3ExceptionInterface
{
    public static function fromRemote(string $path, ?\Throwable $previous = null): self
    {
        return new self(
            \sprintf('Unable to read "%s" from the remote storage.', $path),
            0,
            $previous,
        );
    }

    public static function atLocation(string $path, string $reason, ?\Throwable $previous = null): self
    {
        return new self(
            \sprintf('Unable to cache file at "%s": %s', $path, $reason),
            0,
            $previous,
        );
    }

    public static function unableToCreateDirectory(string $directory): self
    {
        return new self(\sprintf('Unable to create the cache directory "%s".', $directory));
    }
}
