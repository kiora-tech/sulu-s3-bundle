<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\DependencyInjection;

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
 */
final class Configuration implements ConfigurationInterface
{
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
                    ->scalarPrototype()->end()
                    ->info('Environments where S3 storage should be used')
                ->end()
                ->arrayNode('s3')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('endpoint')
                            ->defaultValue('%env(S3_ENDPOINT)%')
                            ->info('S3 endpoint URL')
                        ->end()
                        ->scalarNode('bucket')
                            ->defaultValue('%env(S3_BUCKET)%')
                            ->info('S3 bucket name')
                        ->end()
                        ->scalarNode('region')
                            ->defaultValue('%env(S3_REGION)%')
                            ->info('S3 region')
                        ->end()
                        ->scalarNode('access_key')
                            ->defaultValue('%env(S3_ACCESS_KEY)%')
                            ->info('S3 access key')
                        ->end()
                        ->scalarNode('secret_key')
                            ->defaultValue('%env(S3_SECRET_KEY)%')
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
                            ->info('AWS SDK version')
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
                            ->info('Path for local storage fallback')
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
