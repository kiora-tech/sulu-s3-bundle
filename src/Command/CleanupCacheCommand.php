<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Command;

use KioraTech\SuluS3Bundle\Storage\StreamingFlysystemStorage;
use Sulu\Bundle\MediaBundle\Media\Storage\StorageInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Console command to clean up expired cache files from StreamingFlysystemStorage.
 *
 * Usage:
 *   bin/console sulu:s3:cleanup-cache
 *   bin/console sulu:s3:cleanup-cache --dry-run
 */
#[AsCommand(
    name: 'sulu:s3:cleanup-cache',
    description: 'Clean up expired S3 media cache files',
)]
final class CleanupCacheCommand extends Command
{
    public function __construct(
        private readonly StorageInterface $storage,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'dry-run',
                'd',
                InputOption::VALUE_NONE,
                'Show what would be deleted without actually deleting',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$this->storage instanceof StreamingFlysystemStorage) {
            $io->warning('S3 streaming storage is not active. Nothing to clean up.');

            return Command::SUCCESS;
        }

        $dryRun = (bool) $input->getOption('dry-run');
        $tempDir = $this->storage->getTempDir();
        $cacheTtl = $this->storage->getCacheTtl();

        $io->title('S3 Media Cache Cleanup');
        $io->text([
            \sprintf('Cache directory: %s', $tempDir),
            \sprintf('Cache TTL: %d seconds', $cacheTtl),
        ]);

        if ($dryRun) {
            $io->note('Dry run mode - no files will be deleted');
            $count = $this->countExpiredFiles($tempDir, $cacheTtl);
            $io->success(\sprintf('Would delete %d expired cache files.', $count));
        } else {
            $deleted = $this->storage->cleanupCache();
            $io->success(\sprintf('Deleted %d expired cache files.', $deleted));
        }

        return Command::SUCCESS;
    }

    /**
     * Count expired files without deleting them.
     */
    private function countExpiredFiles(string $tempDir, int $cacheTtl): int
    {
        if (!\is_dir($tempDir)) {
            return 0;
        }

        $count = 0;
        $now = \time();

        $iterator = new \DirectoryIterator($tempDir);
        foreach ($iterator as $file) {
            if ($file->isDot() || !$file->isFile()) {
                continue;
            }

            if (($now - $file->getMTime()) > $cacheTtl) {
                ++$count;
            }
        }

        return $count;
    }
}
