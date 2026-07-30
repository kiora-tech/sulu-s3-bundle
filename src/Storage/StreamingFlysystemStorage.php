<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Storage;

use KioraTech\SuluS3Bundle\Exception\UnableToCacheFile;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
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
 * - Automatic caching of remote files locally for performance
 * - Crash-safe, concurrency-safe cache writes (write to a unique part file,
 *   then atomically rename it into place)
 * - Cache invalidation when a file is removed or moved on the remote storage
 * - Configurable cache TTL, temp directory and permissions
 * - Files are served via PHP (TYPE_LOCAL) to handle authentication
 *
 * @phpstan-import-type StorageOptions from StorageInterface
 */
final class StreamingFlysystemStorage extends FlysystemStorage
{
    /**
     * Suffix used for in-flight downloads, before they are renamed into place.
     */
    private const PART_SUFFIX = '.part';

    /**
     * Maximum length of the human-readable part of a cache file name.
     *
     * Keeps the whole name below the 255 bytes limit enforced by most
     * filesystems, even once the hash prefix and extension are added.
     */
    private const MAX_READABLE_NAME_LENGTH = 100;

    private readonly FilesystemOperator $filesystem;
    private readonly string $tempDir;
    private readonly int $cacheTtl;
    private readonly int $dirPermissions;
    private readonly int $filePermissions;
    private readonly LoggerInterface $logger;

    private bool $tempDirChecked = false;

    /**
     * @param FilesystemOperator $filesystem      The Flysystem filesystem
     * @param FilesystemAdapter  $adapter         The Flysystem adapter
     * @param int                $segments        Number of path segments for file organization
     * @param string|null        $rootPath        Root path for file storage
     * @param string|null        $tempDir         Temporary directory for cached files
     * @param int                $cacheTtl        Cache TTL in seconds (0 to always refresh)
     * @param int                $dirPermissions  Permissions of the cache directory
     * @param int                $filePermissions Permissions of the cached files
     */
    public function __construct(
        FilesystemOperator $filesystem,
        FilesystemAdapter $adapter,
        int $segments,
        ?string $rootPath,
        ?string $tempDir = null,
        int $cacheTtl = 3600,
        int $dirPermissions = 0o700,
        int $filePermissions = 0o600,
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($filesystem, $adapter, $segments, $rootPath);

        $this->filesystem = $filesystem;
        $this->cacheTtl = max(0, $cacheTtl);
        $this->tempDir = rtrim($tempDir ?? sys_get_temp_dir().'/sulu-media', '/');
        $this->dirPermissions = $dirPermissions;
        $this->filePermissions = $filePermissions;
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * Always return TYPE_LOCAL to force streaming via PHP.
     *
     * This ensures Sulu serves files through PHP rather than redirecting
     * to a public S3 URL (which wouldn't work with private buckets).
     *
     * @param StorageOptions $storageOptions
     */
    public function getType(array $storageOptions): string
    {
        return StorageInterface::TYPE_LOCAL;
    }

    /**
     * Get path to file, creating a temp file from the remote storage if needed.
     *
     * Files are cached locally for the configured TTL to reduce remote requests
     * and improve response times for frequently accessed files.
     *
     * @param StorageOptions $storageOptions
     *
     * @throws UnableToCacheFile when the file cannot be materialised locally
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
     * Remove the file from the remote storage and drop its local cache entry.
     *
     * Without the invalidation, a deleted media would keep being served from
     * the local cache until its TTL expires.
     *
     * @param StorageOptions $storageOptions
     */
    public function remove(array $storageOptions): void
    {
        parent::remove($storageOptions);

        $this->invalidate($storageOptions);
    }

    /**
     * Move the file on the remote storage and drop the source cache entry.
     *
     * @param StorageOptions $sourceStorageOptions
     * @param StorageOptions $targetStorageOptions
     *
     * @return StorageOptions
     */
    public function move(array $sourceStorageOptions, array $targetStorageOptions): array
    {
        $result = parent::move($sourceStorageOptions, $targetStorageOptions);

        $this->invalidate($sourceStorageOptions);

        return $result;
    }

    /**
     * Drop the cached copy of a file, if any.
     *
     * @param StorageOptions $storageOptions
     *
     * @return bool Whether a cached copy was actually deleted
     */
    public function invalidate(array $storageOptions): bool
    {
        $filePath = parent::getFilePath($storageOptions);

        if ($filePath === '') {
            return false;
        }

        return $this->deleteFile($this->getTempPath($filePath));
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
     * Stale part files left behind by an interrupted download are removed as
     * well, but only once they are older than the TTL, so a download running
     * concurrently with the cleanup is never truncated.
     *
     * @param int|null $ttl Override the configured TTL for this run
     *
     * @return array{files: int, bytes: int} Deleted file count and reclaimed bytes
     */
    public function cleanupCache(?int $ttl = null): array
    {
        $ttl = max(0, $ttl ?? $this->cacheTtl);
        $deleted = 0;
        $bytes = 0;

        foreach ($this->findExpiredFiles($ttl) as $file) {
            $size = $file->getSize();

            if ($this->deleteFile($file->getPathname())) {
                ++$deleted;
                $bytes += $size === false ? 0 : $size;
            }
        }

        return ['files' => $deleted, 'bytes' => $bytes];
    }

    /**
     * Count expired cache files and the disk space they use, without deleting.
     *
     * @param int|null $ttl Override the configured TTL for this run
     *
     * @return array{files: int, bytes: int}
     */
    public function inspectCache(?int $ttl = null): array
    {
        $ttl = max(0, $ttl ?? $this->cacheTtl);
        $count = 0;
        $bytes = 0;

        foreach ($this->findExpiredFiles($ttl) as $file) {
            ++$count;
            $size = $file->getSize();
            $bytes += $size === false ? 0 : $size;
        }

        return ['files' => $count, 'bytes' => $bytes];
    }

    /**
     * Iterate over the cache entries that are older than the given TTL.
     *
     * @return \Generator<int, \SplFileInfo>
     */
    private function findExpiredFiles(int $ttl): \Generator
    {
        if (!is_dir($this->tempDir)) {
            return;
        }

        try {
            $iterator = new \DirectoryIterator($this->tempDir);
        } catch (\UnexpectedValueException $exception) {
            $this->logger->warning('Unable to read the Sulu S3 cache directory.', [
                'directory' => $this->tempDir,
                'exception' => $exception,
            ]);

            return;
        }

        $now = time();

        foreach ($iterator as $file) {
            if ($file->isDot() || !$file->isFile()) {
                continue;
            }

            $mtime = @$file->getMTime();

            // The file disappeared between the listing and the stat call.
            if ($mtime === false) {
                continue;
            }

            if (($now - $mtime) > $ttl) {
                // getFileInfo() returns a detached SplFileInfo, safe to yield
                // while the DirectoryIterator keeps moving.
                yield $file->getFileInfo();
            }
        }
    }

    /**
     * Generate a stable, collision-free and filesystem-safe cache path.
     */
    private function getTempPath(string $filePath): string
    {
        $hash = hash('xxh128', $filePath);
        $basename = basename($filePath);
        $extension = pathinfo($basename, \PATHINFO_EXTENSION);

        // Keep a readable suffix to ease debugging, but strip anything that
        // could escape the cache directory or upset the filesystem.
        $readable = preg_replace('/[^A-Za-z0-9._-]+/', '-', $basename) ?? '';
        $readable = trim(substr($readable, 0, self::MAX_READABLE_NAME_LENGTH), '.-');

        $name = $readable === '' ? $hash : $hash.'_'.$readable;

        // substr() may have cut the extension off; put it back so that content
        // type sniffing on the served file keeps working.
        if ($extension !== '' && !str_ends_with($name, '.'.$extension)) {
            $name .= '.'.strtolower(substr($extension, 0, 16));
        }

        return $this->tempDir.'/'.$name;
    }

    /**
     * Check if the cached file should be refreshed.
     */
    private function shouldRefreshCache(string $tempPath): bool
    {
        // If caching is disabled, always refresh.
        if ($this->cacheTtl === 0) {
            return true;
        }

        $mtime = @filemtime($tempPath);

        // Missing file, or a stat that failed because it just got removed.
        if ($mtime === false) {
            return true;
        }

        return (time() - $mtime) > $this->cacheTtl;
    }

    /**
     * Download a file from the remote storage into the local cache.
     *
     * The download goes to a unique part file which is then renamed into place.
     * rename() is atomic within a filesystem, so a reader either sees the
     * previous complete file or the new complete one -- never a partial one --
     * and concurrent downloads of the same file cannot corrupt each other.
     *
     * @throws UnableToCacheFile
     */
    private function cacheFile(string $filePath, string $tempPath): void
    {
        $this->ensureTempDirExists();

        $partPath = \sprintf('%s.%s%s', $tempPath, bin2hex(random_bytes(8)), self::PART_SUFFIX);

        try {
            $stream = $this->filesystem->readStream($filePath);
        } catch (FilesystemException $exception) {
            $this->logger->error('Unable to read a media file from the remote storage.', [
                'path' => $filePath,
                'exception' => $exception,
            ]);

            throw UnableToCacheFile::fromRemote($filePath, $exception);
        }

        $partHandle = @fopen($partPath, 'w');

        if ($partHandle === false) {
            $this->closeStream($stream);

            throw UnableToCacheFile::atLocation($partPath, 'the file could not be opened for writing');
        }

        try {
            $copied = @stream_copy_to_stream($stream, $partHandle);

            if ($copied === false) {
                throw UnableToCacheFile::atLocation($partPath, 'the download could not be written to disk');
            }

            if (!fflush($partHandle)) {
                throw UnableToCacheFile::atLocation($partPath, 'the download could not be flushed to disk');
            }

            fclose($partHandle);
            $partHandle = null;

            @chmod($partPath, $this->filePermissions);

            if (!@rename($partPath, $tempPath)) {
                throw UnableToCacheFile::atLocation($tempPath, 'the download could not be moved into the cache');
            }
        } catch (\Throwable $exception) {
            if ($partHandle !== null) {
                fclose($partHandle);
            }

            $this->deleteFile($partPath);

            $this->logger->error('Unable to cache a media file locally.', [
                'path' => $filePath,
                'temp_path' => $tempPath,
                'exception' => $exception,
            ]);

            throw $exception;
        } finally {
            $this->closeStream($stream);
        }
    }

    /**
     * @param mixed|resource $stream
     */
    private function closeStream(mixed $stream): void
    {
        if (\is_resource($stream)) {
            fclose($stream);
        }
    }

    /**
     * Delete a file, tolerating a concurrent deletion.
     */
    private function deleteFile(string $path): bool
    {
        if (!is_file($path)) {
            return false;
        }

        if (@unlink($path)) {
            return true;
        }

        // Another process may have removed it in the meantime, which is fine.
        if (!file_exists($path)) {
            return false;
        }

        $this->logger->warning('Unable to delete a Sulu S3 cache file.', ['path' => $path]);

        return false;
    }

    /**
     * Ensure the temp directory exists, checking the filesystem only once.
     *
     * @throws UnableToCacheFile
     */
    private function ensureTempDirExists(): void
    {
        if ($this->tempDirChecked && is_dir($this->tempDir)) {
            return;
        }

        if (!is_dir($this->tempDir) && !@mkdir($this->tempDir, $this->dirPermissions, true) && !is_dir($this->tempDir)) {
            throw UnableToCacheFile::unableToCreateDirectory($this->tempDir);
        }

        if (!is_writable($this->tempDir)) {
            throw UnableToCacheFile::atLocation($this->tempDir, 'the cache directory is not writable');
        }

        $this->tempDirChecked = true;
    }
}
