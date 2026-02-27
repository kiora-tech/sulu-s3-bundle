<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Tests\DependencyInjection;

use KioraTech\SuluS3Bundle\DependencyInjection\Configuration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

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

    /**
     * @param array<string, mixed> $configs
     *
     * @return array<string, mixed>
     */
    private function processConfiguration(array $configs): array
    {
        $processor = new Processor();
        $configuration = new Configuration();

        return $processor->processConfiguration($configuration, $configs);
    }
}
