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
 *   bin/console sulu:s3:cleanup-cache --ttl=86400
 */
#[AsCommand(
    name: 'sulu:s3:cleanup-cache',
    description: 'Clean up expired S3 media cache files',
)]
final class CleanupCacheCommand extends Command
{
    public function __construct(
        private readonly ?StorageInterface $storage = null,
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
            )
            ->addOption(
                'ttl',
                null,
                InputOption::VALUE_REQUIRED,
                'Delete files older than this many seconds, instead of the configured TTL',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$this->storage instanceof StreamingFlysystemStorage) {
            $io->warning('S3 streaming storage is not active. Nothing to clean up.');

            return Command::SUCCESS;
        }

        $ttl = $this->resolveTtl($input, $io);

        if ($ttl === null) {
            return Command::INVALID;
        }

        $io->title('S3 Media Cache Cleanup');
        $io->definitionList(
            ['Cache directory' => $this->storage->getTempDir()],
            ['TTL' => \sprintf('%d seconds', $ttl)],
        );

        if ($input->getOption('dry-run')) {
            $io->note('Dry run mode - no files will be deleted');
            $result = $this->storage->inspectCache($ttl);

            $io->success(\sprintf(
                'Would delete %d expired cache files (%s).',
                $result['files'],
                self::formatBytes($result['bytes']),
            ));

            return Command::SUCCESS;
        }

        $result = $this->storage->cleanupCache($ttl);

        $io->success(\sprintf(
            'Deleted %d expired cache files (%s reclaimed).',
            $result['files'],
            self::formatBytes($result['bytes']),
        ));

        return Command::SUCCESS;
    }

    /**
     * @return int|null The TTL to apply, or null when the input is invalid
     */
    private function resolveTtl(InputInterface $input, SymfonyStyle $io): ?int
    {
        $ttl = $input->getOption('ttl');

        if ($ttl === null) {
            return $this->storage instanceof StreamingFlysystemStorage
                ? $this->storage->getCacheTtl()
                : 0;
        }

        if (!\is_string($ttl) || !ctype_digit($ttl)) {
            $io->error('The --ttl option expects a positive number of seconds.');

            return null;
        }

        return (int) $ttl;
    }

    private static function formatBytes(int $bytes): string
    {
        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
        $value = (float) $bytes;
        $unit = 0;

        while ($value >= 1024 && $unit < \count($units) - 1) {
            $value /= 1024;
            ++$unit;
        }

        return \sprintf('%s %s', round($value, $unit === 0 ? 0 : 1), $units[$unit]);
    }
}
