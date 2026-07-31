<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Tests\DependencyInjection;

use KioraTech\SuluS3Bundle\Command\CleanupCacheCommand;
use KioraTech\SuluS3Bundle\DependencyInjection\Configuration;
use KioraTech\SuluS3Bundle\DependencyInjection\SuluS3Extension;
use League\Flysystem\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[CoversClass(SuluS3Extension::class)]
final class SuluS3ExtensionTest extends TestCase
{
    #[Test]
    public function theAliasMatchesTheConfigurationRootNode(): void
    {
        self::assertSame('sulu_s3', (new SuluS3Extension())->getAlias());
    }

    #[Test]
    public function itExposesTheTopLevelOptionsAsParameters(): void
    {
        $container = $this->load();

        self::assertTrue($container->getParameter('sulu_s3.enabled'));
        self::assertSame(['prod', 'stage'], $container->getParameter('sulu_s3.environments'));
        self::assertSame(
            Configuration::DEFAULT_ADAPTER_SERVICE,
            $container->getParameter('sulu_s3.adapter_service'),
        );
    }

    #[Test]
    public function theWholeS3SectionIsExposedInASingleParameter(): void
    {
        $container = $this->load([
            'sulu_s3' => ['s3' => ['bucket' => 'media', 'default_visibility' => Visibility::PRIVATE]],
        ]);

        $s3 = $container->getParameter(SuluS3Extension::S3_PARAMETER);

        self::assertIsArray($s3);
        self::assertSame('media', $s3['bucket']);
        self::assertSame(Visibility::PRIVATE, $s3['default_visibility']);
        self::assertTrue($s3['strip_acl']);
    }

    #[Test]
    public function everyS3OptionIsAlsoExposedIndividually(): void
    {
        $container = $this->load(['sulu_s3' => ['s3' => ['bucket' => 'media']]]);

        self::assertSame('media', $container->getParameter('sulu_s3.s3.bucket'));
        self::assertSame(3, $container->getParameter('sulu_s3.s3.max_retries'));
        self::assertSame(30.0, $container->getParameter('sulu_s3.s3.timeout'));
    }

    #[Test]
    public function theStreamingAndFallbackOptionsAreExposed(): void
    {
        $container = $this->load(['sulu_s3' => ['streaming' => ['cache_ttl' => 60]]]);

        self::assertTrue($container->getParameter('sulu_s3.streaming.enabled'));
        self::assertSame(60, $container->getParameter('sulu_s3.streaming.cache_ttl'));
        self::assertSame(0o700, $container->getParameter('sulu_s3.streaming.dir_permissions'));
        self::assertSame(0o600, $container->getParameter('sulu_s3.streaming.file_permissions'));
        self::assertTrue($container->getParameter('sulu_s3.fallback.enabled'));
    }

    #[Test]
    public function theCleanupCommandIsRegistered(): void
    {
        $container = $this->load();

        self::assertTrue($container->hasDefinition(CleanupCacheCommand::class));
        self::assertArrayHasKey(
            'console.command',
            $container->getDefinition(CleanupCacheCommand::class)->getTags(),
        );
    }

    /**
     * @param array{sulu_s3?: array<string, mixed>} $config
     */
    private function load(array $config = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'prod');

        $configs = \array_key_exists('sulu_s3', $config) ? [$config['sulu_s3']] : [];

        (new SuluS3Extension())->load($configs, $container);

        return $container;
    }
}
