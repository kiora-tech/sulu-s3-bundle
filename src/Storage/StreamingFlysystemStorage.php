<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Storage;

use League\Flysystem\FilesystemAdapter;
use League\Flysystem\FilesystemOperator;
use Sulu\Bundle\MediaBundle\Media\Storage\FlysystemStorage;
use Sulu\Bundle\MediaBundle\Media\Storage\StorageInterface;

/**
 * Custom FlysystemStorage that streams files via PHP instead of redirecting.
 *
 * This is necessary because Garage S3 (and similar private S3 setups) doesn't
 * support anonymous access, so public URL redirects don't work. Instead, we
 * stream files through PHP by creating temporary local files.
 *
 * Features:
 * - Automatic caching of S3 files locally for performance
 * - Configurable cache TTL
 * - Configurable temp directory
 * - Files are served via PHP (TYPE_LOCAL) to handle authentication
 */
final class StreamingFlysystemStorage extends FlysystemStorage
{
    private FilesystemOperator $filesystem;
    private string $tempDir;
    private int $cacheTtl;

    /**
     * @param FilesystemOperator $filesystem The Flysystem filesystem
     * @param FilesystemAdapter $adapter The Flysystem adapter
     * @param int $segments Number of path segments for file organization
     * @param string|null $rootPath Root path for file storage
     * @param string|null $tempDir Temporary directory for cached files
     * @param int $cacheTtl Cache TTL in seconds (0 to disable caching)
     */
    public function __construct(
        FilesystemOperator $filesystem,
        FilesystemAdapter $adapter,
        int $segments,
        ?string $rootPath,
        ?string $tempDir = null,
        int $cacheTtl = 3600,
    ) {
        parent::__construct($filesystem, $adapter, $segments, $rootPath);

        $this->filesystem = $filesystem;
        $this->cacheTtl = $cacheTtl;
        $this->tempDir = $tempDir ?? \sys_get_temp_dir() . '/sulu-media';

        $this->ensureTempDirExists();
    }

    /**
     * Always return TYPE_LOCAL to force streaming via PHP.
     *
     * This ensures Sulu serves files through PHP rather than redirecting
     * to a public S3 URL (which wouldn't work with private buckets).
     *
     * @param array<string, mixed> $storageOptions
     */
    public function getType(array $storageOptions): string
    {
        return StorageInterface::TYPE_LOCAL;
    }

    /**
     * Get path to file, creating a temp file from S3 if needed.
     *
     * Files are cached locally for the configured TTL to reduce S3 requests
     * and improve response times for frequently accessed files.
     *
     * @param array<string, mixed> $storageOptions
     */
    public function getPath(array $storageOptions): string
    {
        $filePath = parent::getFilePath($storageOptions);
        $tempPath = $this->getTempPath($filePath);

        if ($this->shouldRefreshCache($tempPath)) {
            $this->cacheFile($filePath, $tempPath);
        }

        return $tempPath;
    }

    /**
     * Get the temporary directory path.
     */
    public function getTempDir(): string
    {
        return $this->tempDir;
    }

    /**
     * Get the cache TTL in seconds.
     */
    public function getCacheTtl(): int
    {
        return $this->cacheTtl;
    }

    /**
     * Clean up expired cache files.
     *
     * This can be called from a console command or cron job to clean up
     * old cached files and free disk space.
     *
     * @return int Number of files deleted
     */
    public function cleanupCache(): int
    {
        if (!\is_dir($this->tempDir)) {
            return 0;
        }

        $deleted = 0;
        $now = \time();

        $iterator = new \DirectoryIterator($this->tempDir);
        foreach ($iterator as $file) {
            if ($file->isDot() || !$file->isFile()) {
                continue;
            }

            if (($now - $file->getMTime()) > $this->cacheTtl) {
                if (\unlink($file->getPathname())) {
                    ++$deleted;
                }
            }
        }

        return $deleted;
    }

    /**
     * Generate a unique temp path for the given S3 file path.
     */
    private function getTempPath(string $filePath): string
    {
        $hash = \md5($filePath);
        $basename = \basename($filePath);

        return $this->tempDir . '/' . $hash . '_' . $basename;
    }

    /**
     * Check if the cached file should be refreshed.
     */
    private function shouldRefreshCache(string $tempPath): bool
    {
        if (!\file_exists($tempPath)) {
            return true;
        }

        // If caching is disabled, always refresh
        if (0 === $this->cacheTtl) {
            return true;
        }

        $fileAge = \time() - \filemtime($tempPath);

        return $fileAge > $this->cacheTtl;
    }

    /**
     * Download file from S3 to local cache.
     */
    private function cacheFile(string $filePath, string $tempPath): void
    {
        $stream = $this->filesystem->readStream($filePath);

        $tempHandle = \fopen($tempPath, 'w');
        if (false === $tempHandle) {
            throw new \RuntimeException(
                \sprintf('Failed to open temp file for writing: %s', $tempPath),
            );
        }

        try {
            \stream_copy_to_stream($stream, $tempHandle);
        } finally {
            \fclose($tempHandle);
            if (\is_resource($stream)) {
                \fclose($stream);
            }
        }
    }

    /**
     * Ensure the temp directory exists.
     */
    private function ensureTempDirExists(): void
    {
        if (!\is_dir($this->tempDir)) {
            if (!\mkdir($this->tempDir, 0755, true) && !\is_dir($this->tempDir)) {
                throw new \RuntimeException(
                    \sprintf('Failed to create temp directory: %s', $this->tempDir),
                );
            }
        }
    }
}
