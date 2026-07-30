<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Tests\Storage;

use KioraTech\SuluS3Bundle\Exception\UnableToCacheFile;
use KioraTech\SuluS3Bundle\Storage\StreamingFlysystemStorage;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\MediaBundle\Media\Storage\StorageInterface;

#[CoversClass(StreamingFlysystemStorage::class)]
final class StreamingFlysystemStorageTest extends TestCase
{
    private const OPTIONS = ['directory' => 'media', 'segment' => '01', 'fileName' => 'photo.jpg'];

    private string $tempDir;
    private InMemoryFilesystemAdapter $adapter;
    private Filesystem $filesystem;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir().'/sulu-s3-test-'.bin2hex(random_bytes(6));
        $this->adapter = new InMemoryFilesystemAdapter();
        $this->filesystem = new Filesystem($this->adapter);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    #[Test]
    public function getTypeIsAlwaysLocalSoFilesAreStreamedThroughPhp(): void
    {
        $storage = $this->createStorage();

        self::assertSame(StorageInterface::TYPE_LOCAL, $storage->getType([]));
        self::assertSame(StorageInterface::TYPE_LOCAL, $storage->getType(self::OPTIONS));
    }

    #[Test]
    public function getPathDownloadsTheFileIntoTheCacheDirectory(): void
    {
        $this->filesystem->write('media/01/photo.jpg', 'remote-content');
        $storage = $this->createStorage();

        $path = $storage->getPath(self::OPTIONS);

        self::assertFileExists($path);
        self::assertStringStartsWith($this->tempDir.'/', $path);
        self::assertSame('remote-content', file_get_contents($path));
    }

    #[Test]
    public function getPathKeepsTheExtensionSoContentSniffingKeepsWorking(): void
    {
        $this->filesystem->write('media/01/photo.jpg', 'remote-content');
        $storage = $this->createStorage();

        self::assertSame('jpg', pathinfo($storage->getPath(self::OPTIONS), \PATHINFO_EXTENSION));
    }

    #[Test]
    public function getPathServesTheCachedCopyWhileTheTtlHasNotExpired(): void
    {
        $this->filesystem->write('media/01/photo.jpg', 'first');
        $storage = $this->createStorage(cacheTtl: 3600);

        $path = $storage->getPath(self::OPTIONS);
        $this->filesystem->write('media/01/photo.jpg', 'second');

        self::assertSame($path, $storage->getPath(self::OPTIONS));
        self::assertSame('first', file_get_contents($path));
    }

    #[Test]
    public function getPathRefreshesTheCachedCopyOnceTheTtlHasExpired(): void
    {
        $this->filesystem->write('media/01/photo.jpg', 'first');
        $storage = $this->createStorage(cacheTtl: 60);

        $path = $storage->getPath(self::OPTIONS);
        $this->filesystem->write('media/01/photo.jpg', 'second');
        touch($path, time() - 120);

        self::assertSame('second', file_get_contents($storage->getPath(self::OPTIONS)));
    }

    #[Test]
    public function aZeroTtlDisablesCachingEntirely(): void
    {
        $this->filesystem->write('media/01/photo.jpg', 'first');
        $storage = $this->createStorage(cacheTtl: 0);

        $storage->getPath(self::OPTIONS);
        $this->filesystem->write('media/01/photo.jpg', 'second');

        self::assertSame('second', file_get_contents($storage->getPath(self::OPTIONS)));
    }

    #[Test]
    public function getPathThrowsWhenTheFileIsMissingRemotely(): void
    {
        $storage = $this->createStorage();

        $this->expectException(UnableToCacheFile::class);
        $this->expectExceptionMessage('media/01/photo.jpg');

        $storage->getPath(self::OPTIONS);
    }

    #[Test]
    public function afailedDownloadLeavesNoPartialFileBehind(): void
    {
        $storage = $this->createStorage();

        try {
            $storage->getPath(self::OPTIONS);
        } catch (UnableToCacheFile) {
            // expected
        }

        self::assertSame([], $this->listCacheDir(), 'The cache directory should contain no leftover part file.');
    }

    #[Test]
    public function cachedFilesAreNotReadableByOtherUsers(): void
    {
        $this->filesystem->write('media/01/photo.jpg', 'remote-content');
        $storage = $this->createStorage();

        $path = $storage->getPath(self::OPTIONS);

        self::assertSame('0600', substr(\sprintf('%o', fileperms($path)), -4));
    }

    #[Test]
    public function removeAlsoDropsTheCachedCopy(): void
    {
        $this->filesystem->write('media/01/photo.jpg', 'remote-content');
        $storage = $this->createStorage();
        $path = $storage->getPath(self::OPTIONS);

        $storage->remove(self::OPTIONS);

        self::assertFileDoesNotExist($path, 'A removed media must not keep being served from the cache.');
        self::assertFalse($this->filesystem->fileExists('media/01/photo.jpg'));
    }

    #[Test]
    public function moveAlsoDropsTheCachedCopyOfTheSource(): void
    {
        $this->filesystem->write('media/01/photo.jpg', 'remote-content');
        $storage = $this->createStorage();
        $path = $storage->getPath(self::OPTIONS);

        $storage->move(self::OPTIONS, ['directory' => 'media', 'segment' => '02', 'fileName' => 'photo.jpg']);

        self::assertFileDoesNotExist($path);
    }

    #[Test]
    public function invalidateReportsWhetherSomethingWasCached(): void
    {
        $this->filesystem->write('media/01/photo.jpg', 'remote-content');
        $storage = $this->createStorage();

        self::assertFalse($storage->invalidate(self::OPTIONS), 'Nothing was cached yet.');

        $storage->getPath(self::OPTIONS);

        self::assertTrue($storage->invalidate(self::OPTIONS));
        self::assertFalse($storage->invalidate(self::OPTIONS));
    }

    #[Test]
    public function cleanupCacheDeletesExpiredFilesAndReportsReclaimedSpace(): void
    {
        $this->filesystem->write('media/01/photo.jpg', str_repeat('a', 2048));
        $storage = $this->createStorage(cacheTtl: 60);
        $path = $storage->getPath(self::OPTIONS);
        touch($path, time() - 120);

        $result = $storage->cleanupCache();

        self::assertSame(1, $result['files']);
        self::assertSame(2048, $result['bytes']);
        self::assertFileDoesNotExist($path);
    }

    #[Test]
    public function cleanupCacheKeepsFilesThatAreStillFresh(): void
    {
        $this->filesystem->write('media/01/photo.jpg', 'remote-content');
        $storage = $this->createStorage(cacheTtl: 3600);
        $path = $storage->getPath(self::OPTIONS);

        self::assertSame(['files' => 0, 'bytes' => 0], $storage->cleanupCache());
        self::assertFileExists($path);
    }

    #[Test]
    public function cleanupCacheAcceptsATtlOverride(): void
    {
        $this->filesystem->write('media/01/photo.jpg', 'remote-content');
        $storage = $this->createStorage(cacheTtl: 3600);
        $path = $storage->getPath(self::OPTIONS);
        touch($path, time() - 120);

        self::assertSame(0, $storage->cleanupCache()['files']);
        self::assertSame(1, $storage->cleanupCache(60)['files']);
    }

    #[Test]
    public function inspectCacheCountsWithoutDeleting(): void
    {
        $this->filesystem->write('media/01/photo.jpg', 'remote-content');
        $storage = $this->createStorage(cacheTtl: 60);
        $path = $storage->getPath(self::OPTIONS);
        touch($path, time() - 120);

        $result = $storage->inspectCache();

        self::assertSame(1, $result['files']);
        self::assertSame(14, $result['bytes']);
        self::assertFileExists($path);
    }

    #[Test]
    public function cleanupCacheIsANoopWhenTheDirectoryWasNeverCreated(): void
    {
        $storage = $this->createStorage();

        self::assertDirectoryDoesNotExist($this->tempDir);
        self::assertSame(['files' => 0, 'bytes' => 0], $storage->cleanupCache());
        self::assertSame(['files' => 0, 'bytes' => 0], $storage->inspectCache());
    }

    #[Test]
    public function theCacheDirectoryIsOnlyCreatedOnFirstUse(): void
    {
        $this->filesystem->write('media/01/photo.jpg', 'remote-content');
        $storage = $this->createStorage();

        self::assertDirectoryDoesNotExist($this->tempDir, 'Building the service must not touch the filesystem.');

        $storage->getPath(self::OPTIONS);

        self::assertDirectoryExists($this->tempDir);
    }

    #[Test]
    public function differentRemotePathsNeverShareACacheEntry(): void
    {
        $this->filesystem->write('media/01/photo.jpg', 'first');
        $this->filesystem->write('media/02/photo.jpg', 'second');
        $storage = $this->createStorage();

        $first = $storage->getPath(self::OPTIONS);
        $second = $storage->getPath(['directory' => 'media', 'segment' => '02', 'fileName' => 'photo.jpg']);

        self::assertNotSame($first, $second);
        self::assertSame('first', file_get_contents($first));
        self::assertSame('second', file_get_contents($second));
    }

    #[Test]
    public function hostileFileNamesCannotEscapeTheCacheDirectory(): void
    {
        $fileName = '../../etc/passwd';
        $this->filesystem->write('media/01/'.$fileName, 'remote-content');
        $storage = $this->createStorage();

        $path = $storage->getPath(['directory' => 'media', 'segment' => '01', 'fileName' => $fileName]);

        self::assertSame($this->tempDir, \dirname($path));
        self::assertStringNotContainsString('..', basename($path));
    }

    #[Test]
    public function veryLongFileNamesStayWithinFilesystemLimits(): void
    {
        $fileName = str_repeat('a', 400).'.jpg';
        $this->filesystem->write('media/01/'.$fileName, 'remote-content');
        $storage = $this->createStorage();

        $path = $storage->getPath(['directory' => 'media', 'segment' => '01', 'fileName' => $fileName]);

        self::assertLessThanOrEqual(255, \strlen(basename($path)));
        self::assertFileExists($path);
    }

    #[Test]
    public function theConfiguredTtlIsExposedAndNeverNegative(): void
    {
        self::assertSame(120, $this->createStorage(cacheTtl: 120)->getCacheTtl());
        self::assertSame(0, $this->createStorage(cacheTtl: -5)->getCacheTtl());
    }

    #[Test]
    public function theTempDirDefaultsToTheSystemTemporaryDirectory(): void
    {
        $storage = new StreamingFlysystemStorage($this->filesystem, $this->adapter, 10, null, null);

        self::assertSame(sys_get_temp_dir().'/sulu-media', $storage->getTempDir());
    }

    private function createStorage(int $cacheTtl = 3600): StreamingFlysystemStorage
    {
        return new StreamingFlysystemStorage(
            $this->filesystem,
            $this->adapter,
            10,
            null,
            $this->tempDir,
            $cacheTtl,
        );
    }

    /**
     * @return list<string>
     */
    private function listCacheDir(): array
    {
        if (!is_dir($this->tempDir)) {
            return [];
        }

        $entries = scandir($this->tempDir);

        if ($entries === false) {
            return [];
        }

        return array_values(array_diff($entries, ['.', '..']));
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (new \DirectoryIterator($directory) as $file) {
            if (!$file->isDot() && $file->isFile()) {
                @unlink($file->getPathname());
            }
        }

        @rmdir($directory);
    }
}
