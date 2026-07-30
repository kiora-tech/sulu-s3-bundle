<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Tests\DependencyInjection;

use KioraTech\SuluS3Bundle\DependencyInjection\Configuration;
use League\Flysystem\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

/**
 * @phpstan-import-type BundleConfig from Configuration
 */
#[CoversClass(Configuration::class)]
final class ConfigurationTest extends TestCase
{
    #[Test]
    public function defaultConfiguration(): void
    {
        $config = $this->processConfiguration([]);

        self::assertTrue($config['enabled']);
        self::assertSame(['prod', 'stage'], $config['environments']);
        self::assertSame('%env(S3_ENDPOINT)%', $config['s3']['endpoint']);
        self::assertSame('%env(S3_BUCKET)%', $config['s3']['bucket']);
        self::assertSame('%env(S3_REGION)%', $config['s3']['region']);
        self::assertTrue($config['s3']['use_path_style_endpoint']);
        self::assertSame('', $config['s3']['prefix']);
        self::assertTrue($config['streaming']['enabled']);
        self::assertNull($config['streaming']['temp_dir']);
        self::assertSame(3600, $config['streaming']['cache_ttl']);
        self::assertTrue($config['fallback']['enabled']);
    }

    #[Test]
    public function customConfiguration(): void
    {
        $config = $this->processConfiguration([
            'sulu_s3' => [
                'enabled' => false,
                'environments' => ['prod'],
                's3' => [
                    'endpoint' => 'https://custom.s3.endpoint',
                    'bucket' => 'my-bucket',
                    'region' => 'eu-west-1',
                    'access_key' => 'access123',
                    'secret_key' => 'secret456',
                    'use_path_style_endpoint' => false,
                    'prefix' => 'media/',
                ],
                'streaming' => [
                    'enabled' => false,
                    'temp_dir' => '/custom/temp',
                    'cache_ttl' => 7200,
                ],
                'fallback' => [
                    'enabled' => false,
                    'path' => '/custom/storage',
                ],
            ],
        ]);

        self::assertFalse($config['enabled']);
        self::assertSame(['prod'], $config['environments']);
        self::assertSame('https://custom.s3.endpoint', $config['s3']['endpoint']);
        self::assertSame('my-bucket', $config['s3']['bucket']);
        self::assertSame('eu-west-1', $config['s3']['region']);
        self::assertFalse($config['s3']['use_path_style_endpoint']);
        self::assertSame('media/', $config['s3']['prefix']);
        self::assertFalse($config['streaming']['enabled']);
        self::assertSame('/custom/temp', $config['streaming']['temp_dir']);
        self::assertSame(7200, $config['streaming']['cache_ttl']);
        self::assertFalse($config['fallback']['enabled']);
        self::assertSame('/custom/storage', $config['fallback']['path']);
    }

    #[Test]
    public function cacheTtlCanBeZero(): void
    {
        $config = $this->processConfiguration([
            'sulu_s3' => [
                'streaming' => [
                    'cache_ttl' => 0,
                ],
            ],
        ]);

        self::assertSame(0, $config['streaming']['cache_ttl']);
    }

    #[Test]
    public function multipleEnvironments(): void
    {
        $config = $this->processConfiguration([
            'sulu_s3' => [
                'environments' => ['prod', 'stage', 'test'],
            ],
        ]);

        self::assertSame(['prod', 'stage', 'test'], $config['environments']);
    }

    #[Test]
    public function theHardeningDefaultsAreSafe(): void
    {
        $config = $this->processConfiguration([]);

        self::assertSame(Configuration::DEFAULT_ADAPTER_SERVICE, $config['adapter_service']);
        self::assertSame(Visibility::PUBLIC, $config['s3']['default_visibility']);
        self::assertTrue($config['s3']['strip_acl'], 'ACL stripping is what makes Garage work.');
        self::assertSame(5.0, $config['s3']['connect_timeout']);
        self::assertSame(30.0, $config['s3']['timeout']);
        self::assertSame(3, $config['s3']['max_retries']);
        self::assertSame(0o700, $config['streaming']['dir_permissions']);
        self::assertSame(0o600, $config['streaming']['file_permissions']);
    }

    #[Test]
    public function theClientTuningOptionsCanBeOverridden(): void
    {
        $config = $this->processConfiguration([
            'sulu_s3' => [
                's3' => [
                    'default_visibility' => 'private',
                    'strip_acl' => false,
                    'connect_timeout' => 1.5,
                    'timeout' => 10,
                    'max_retries' => 0,
                ],
            ],
        ]);

        self::assertSame(Visibility::PRIVATE, $config['s3']['default_visibility']);
        self::assertFalse($config['s3']['strip_acl']);
        self::assertSame(1.5, $config['s3']['connect_timeout']);
        self::assertSame(10.0, $config['s3']['timeout']);
        self::assertSame(0, $config['s3']['max_retries']);
    }

    #[Test]
    public function anUnknownVisibilityIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->processConfiguration(['sulu_s3' => ['s3' => ['default_visibility' => 'public-read']]]);
    }

    #[Test]
    public function anEmptyRequiredOptionIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('bucket');

        $this->processConfiguration(['sulu_s3' => ['s3' => ['bucket' => '']]]);
    }

    #[Test]
    public function aNegativeTimeoutIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->processConfiguration(['sulu_s3' => ['s3' => ['timeout' => -1]]]);
    }

    #[Test]
    public function aConfigurationThatWouldLeaveNoStorageAtAllIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('no storage would ever be configured');

        $this->processConfiguration([
            'sulu_s3' => [
                'enabled' => true,
                'environments' => [],
                'fallback' => ['enabled' => false],
            ],
        ]);
    }

    #[Test]
    public function anEmptyEnvironmentListIsFineAsLongAsTheFallbackStays(): void
    {
        $config = $this->processConfiguration([
            'sulu_s3' => ['environments' => []],
        ]);

        self::assertSame([], $config['environments']);
    }

    /**
     * @param array<string, mixed> $configs
     *
     * @return BundleConfig
     */
    private function processConfiguration(array $configs): array
    {
        $processor = new Processor();
        $configuration = new Configuration();

        /** @var BundleConfig $config */
        $config = $processor->processConfiguration($configuration, $configs);

        return $config;
    }
}
