<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Tests\Command;

use KioraTech\SuluS3Bundle\Command\CleanupCacheCommand;
use KioraTech\SuluS3Bundle\Storage\StreamingFlysystemStorage;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\MediaBundle\Media\Storage\FlysystemStorage;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(CleanupCacheCommand::class)]
final class CleanupCacheCommandTest extends TestCase
{
    private const OPTIONS = ['directory' => 'media', 'segment' => '01', 'fileName' => 'photo.jpg'];

    private string $tempDir;
    private Filesystem $filesystem;
    private InMemoryFilesystemAdapter $adapter;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir().'/sulu-s3-cmd-'.bin2hex(random_bytes(6));
        $this->adapter = new InMemoryFilesystemAdapter();
        $this->filesystem = new Filesystem($this->adapter);
        $this->filesystem->write('media/01/photo.jpg', str_repeat('a', 4096));
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->tempDir)) {
            return;
        }

        foreach (new \DirectoryIterator($this->tempDir) as $file) {
            if (!$file->isDot() && $file->isFile()) {
                @unlink($file->getPathname());
            }
        }

        @rmdir($this->tempDir);
    }

    #[Test]
    public function itDeletesExpiredCacheFiles(): void
    {
        $storage = $this->createStorage(60);
        $path = $storage->getPath(self::OPTIONS);
        touch($path, time() - 120);

        $tester = $this->execute($storage);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Deleted 1 expired cache files', $tester->getDisplay());
        self::assertStringContainsString('4 KiB reclaimed', $tester->getDisplay());
        self::assertFileDoesNotExist($path);
    }

    #[Test]
    public function dryRunReportsWithoutDeleting(): void
    {
        $storage = $this->createStorage(60);
        $path = $storage->getPath(self::OPTIONS);
        touch($path, time() - 120);

        $tester = $this->execute($storage, ['--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Would delete 1 expired cache files', $tester->getDisplay());
        self::assertFileExists($path);
    }

    #[Test]
    public function theTtlCanBeOverriddenOnTheCommandLine(): void
    {
        $storage = $this->createStorage(86400);
        $path = $storage->getPath(self::OPTIONS);
        touch($path, time() - 120);

        $tester = $this->execute($storage, ['--ttl' => '60']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertFileDoesNotExist($path);
    }

    #[Test]
    public function anInvalidTtlIsRejected(): void
    {
        $tester = $this->execute($this->createStorage(60), ['--ttl' => 'yesterday']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertStringContainsString('positive number of seconds', $tester->getDisplay());
    }

    #[Test]
    public function itWarnsWhenStreamingStorageIsNotActive(): void
    {
        $storage = new FlysystemStorage($this->filesystem, $this->adapter, 10, null);

        $tester = $this->execute($storage);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('not active', $tester->getDisplay());
    }

    #[Test]
    public function itWarnsWhenNoStorageIsWired(): void
    {
        // The service reference is optional so the container still builds
        // without SuluMediaBundle.
        $tester = $this->execute(null);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('not active', $tester->getDisplay());
    }

    /**
     * @param array<string, bool|string> $input
     */
    private function execute(?FlysystemStorage $storage, array $input = []): CommandTester
    {
        $tester = new CommandTester(new CleanupCacheCommand($storage));
        $tester->execute($input);

        return $tester;
    }

    private function createStorage(int $cacheTtl): StreamingFlysystemStorage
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
}
