<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\DependencyInjection;

use League\Flysystem\Visibility;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Configuration for Sulu S3 Bundle.
 *
 * Example configuration in config/packages/sulu_s3.yaml:
 *
 * sulu_s3:
 *     enabled: true
 *     environments:
 *         - prod
 *         - stage
 *     s3:
 *         endpoint: '%env(S3_ENDPOINT)%'
 *         bucket: '%env(S3_BUCKET)%'
 *         region: '%env(S3_REGION)%'
 *         access_key: '%env(S3_ACCESS_KEY)%'
 *         secret_key: '%env(S3_SECRET_KEY)%'
 *         use_path_style_endpoint: true
 *         prefix: ''
 *     streaming:
 *         enabled: true
 *         temp_dir: '%kernel.cache_dir%/sulu-media'
 *         cache_ttl: 3600
 *     fallback:
 *         enabled: true
 *         path: '%kernel.project_dir%/var/storage/default'
 *
 * @phpstan-type S3Config array{
 *     endpoint: string,
 *     bucket: string,
 *     region: string,
 *     access_key: string,
 *     secret_key: string,
 *     use_path_style_endpoint: bool,
 *     prefix: string,
 *     version: string,
 *     default_visibility: string,
 *     strip_acl: bool,
 *     connect_timeout: float,
 *     timeout: float,
 *     max_retries: int,
 * }
 * @phpstan-type StreamingConfig array{
 *     enabled: bool,
 *     temp_dir: string|null,
 *     cache_ttl: int,
 *     dir_permissions: int,
 *     file_permissions: int,
 * }
 * @phpstan-type FallbackConfig array{enabled: bool, path: string}
 * @phpstan-type BundleConfig array{
 *     enabled: bool,
 *     environments: list<string>,
 *     adapter_service: string,
 *     s3: S3Config,
 *     streaming: StreamingConfig,
 *     fallback: FallbackConfig,
 * }
 */
final class Configuration implements ConfigurationInterface
{
    /**
     * Default Flysystem adapter service replaced by this bundle.
     *
     * Sulu builds it as "flysystem.adapter." followed by the value of
     * sulu_media.storage.flysystem_service, which defaults to "default.storage".
     */
    public const DEFAULT_ADAPTER_SERVICE = 'flysystem.adapter.default.storage';

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('sulu_s3');

        $treeBuilder->getRootNode()
            ->children()
                ->booleanNode('enabled')
                    ->defaultTrue()
                    ->info('Enable or disable the S3 storage integration')
                ->end()
                ->arrayNode('environments')
                    ->defaultValue(['prod', 'stage'])
                    ->scalarPrototype()
                        ->cannotBeEmpty()
                    ->end()
                    ->info('Environments where S3 storage should be used')
                ->end()
                ->scalarNode('adapter_service')
                    ->defaultValue(self::DEFAULT_ADAPTER_SERVICE)
                    ->cannotBeEmpty()
                    ->info('Flysystem adapter service replaced by this bundle')
                ->end()
                ->arrayNode('s3')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('endpoint')
                            ->defaultValue('%env(S3_ENDPOINT)%')
                            ->cannotBeEmpty()
                            ->info('S3 endpoint URL')
                        ->end()
                        ->scalarNode('bucket')
                            ->defaultValue('%env(S3_BUCKET)%')
                            ->cannotBeEmpty()
                            ->info('S3 bucket name')
                        ->end()
                        ->scalarNode('region')
                            ->defaultValue('%env(S3_REGION)%')
                            ->cannotBeEmpty()
                            ->info('S3 region')
                        ->end()
                        ->scalarNode('access_key')
                            ->defaultValue('%env(S3_ACCESS_KEY)%')
                            ->cannotBeEmpty()
                            ->info('S3 access key')
                        ->end()
                        ->scalarNode('secret_key')
                            ->defaultValue('%env(S3_SECRET_KEY)%')
                            ->cannotBeEmpty()
                            ->info('S3 secret key')
                        ->end()
                        ->booleanNode('use_path_style_endpoint')
                            ->defaultTrue()
                            ->info('Use path-style endpoint (required for Garage and MinIO)')
                        ->end()
                        ->scalarNode('prefix')
                            ->defaultValue('')
                            ->info('Prefix for all S3 keys')
                        ->end()
                        ->scalarNode('version')
                            ->defaultValue('latest')
                            ->cannotBeEmpty()
                            ->info('AWS SDK version')
                        ->end()
                        ->enumNode('default_visibility')
                            ->values([Visibility::PUBLIC, Visibility::PRIVATE])
                            ->defaultValue(Visibility::PUBLIC)
                            ->info('Visibility reported for every object, since ACLs are never queried')
                        ->end()
                        ->booleanNode('strip_acl')
                            ->defaultTrue()
                            ->info('Remove ACL parameters from every request (required for Garage and MinIO without ACL)')
                        ->end()
                        // Normalised to float so that consumers always receive
                        // the same type, whether the value was written as 10 or 10.0.
                        ->floatNode('connect_timeout')
                            ->defaultValue(5.0)
                            ->min(0)
                            ->beforeNormalization()
                                ->ifTrue(\is_numeric(...))
                                ->then(static fn (string|int|float $value): float => (float) $value)
                            ->end()
                            ->info('Connection timeout in seconds (0 to disable)')
                        ->end()
                        ->floatNode('timeout')
                            ->defaultValue(30.0)
                            ->min(0)
                            ->beforeNormalization()
                                ->ifTrue(\is_numeric(...))
                                ->then(static fn (string|int|float $value): float => (float) $value)
                            ->end()
                            ->info('Request timeout in seconds (0 to disable)')
                        ->end()
                        ->integerNode('max_retries')
                            ->defaultValue(3)
                            ->min(0)
                            ->info('Number of retries performed by the AWS SDK on transient failures')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('streaming')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->defaultTrue()
                            ->info('Enable streaming mode (files served via PHP instead of redirect)')
                        ->end()
                        ->scalarNode('temp_dir')
                            ->defaultNull()
                            ->info('Temporary directory for cached files (defaults to sys_get_temp_dir()/sulu-media)')
                        ->end()
                        ->integerNode('cache_ttl')
                            ->defaultValue(3600)
                            ->min(0)
                            ->info('Cache TTL in seconds for temporary files (0 to disable caching)')
                        ->end()
                        ->integerNode('dir_permissions')
                            ->defaultValue(0o700)
                            ->info('Permissions of the cache directory, as an octal integer (0700 by default)')
                        ->end()
                        ->integerNode('file_permissions')
                            ->defaultValue(0o600)
                            ->info('Permissions of the cached files, as an octal integer (0600 by default)')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('fallback')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->defaultTrue()
                            ->info('Enable fallback to local storage when S3 is not available')
                        ->end()
                        ->scalarNode('path')
                            ->defaultValue('%kernel.project_dir%/var/storage/default')
                            ->cannotBeEmpty()
                            ->info('Path for local storage fallback')
                        ->end()
                    ->end()
                ->end()
            ->end()
            ->validate()
                ->ifTrue(static fn (array $config): bool => $config['enabled'] === true
                    && $config['environments'] === []
                    && $config['fallback']['enabled'] === false)
                ->thenInvalid(
                    'sulu_s3 is enabled but "environments" is empty and the fallback is disabled, '
                    .'so no storage would ever be configured. Either list the environments using S3 '
                    .'or leave "fallback.enabled" to true.',
                )
            ->end()
        ;

        return $treeBuilder;
    }
}
