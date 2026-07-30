<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\DependencyInjection\Compiler;

use KioraTech\SuluS3Bundle\DependencyInjection\Configuration;
use KioraTech\SuluS3Bundle\DependencyInjection\SuluS3Extension;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Shared, defensive access to the parameters set by SuluS3Extension.
 *
 * Compiler passes run even when the extension was never loaded (for instance
 * when the bundle is registered but its configuration lives in an environment
 * that is not being built), so every read tolerates a missing parameter
 * instead of blowing up during compilation.
 *
 * @internal
 */
trait ReadsBundleConfiguration
{
    private function isBundleEnabled(ContainerBuilder $container): bool
    {
        return $this->getBoolParameter($container, 'sulu_s3.enabled', false);
    }

    private function isStreamingEnabled(ContainerBuilder $container): bool
    {
        return $this->getBoolParameter($container, 'sulu_s3.streaming.enabled', false);
    }

    private function isFallbackEnabled(ContainerBuilder $container): bool
    {
        return $this->getBoolParameter($container, 'sulu_s3.fallback.enabled', true);
    }

    /**
     * Whether the environment being compiled should be backed by S3.
     */
    private function shouldUseS3(ContainerBuilder $container): bool
    {
        return \in_array(
            $this->getCurrentEnvironment($container),
            $this->getS3Environments($container),
            true,
        );
    }

    private function getCurrentEnvironment(ContainerBuilder $container): string
    {
        if (!$container->hasParameter('kernel.environment')) {
            return '';
        }

        $environment = $container->getParameter('kernel.environment');

        return \is_string($environment) ? $environment : '';
    }

    /**
     * @return list<string>
     */
    private function getS3Environments(ContainerBuilder $container): array
    {
        if (!$container->hasParameter('sulu_s3.environments')) {
            return ['prod', 'stage'];
        }

        $environments = $container->getParameter('sulu_s3.environments');

        if (!\is_array($environments)) {
            return [];
        }

        return array_values(array_filter($environments, \is_string(...)));
    }

    private function getAdapterServiceId(ContainerBuilder $container): string
    {
        if (!$container->hasParameter('sulu_s3.adapter_service')) {
            return Configuration::DEFAULT_ADAPTER_SERVICE;
        }

        $serviceId = $container->getParameter('sulu_s3.adapter_service');

        return \is_string($serviceId) && $serviceId !== ''
            ? $serviceId
            : Configuration::DEFAULT_ADAPTER_SERVICE;
    }

    /**
     * @return array<string, mixed>
     */
    private function getS3Configuration(ContainerBuilder $container): array
    {
        if (!$container->hasParameter(SuluS3Extension::S3_PARAMETER)) {
            return [];
        }

        $config = $container->getParameter(SuluS3Extension::S3_PARAMETER);

        if (!\is_array($config)) {
            return [];
        }

        /* @var array<string, mixed> $config */
        return $config;
    }

    private function getBoolParameter(ContainerBuilder $container, string $name, bool $default): bool
    {
        if (!$container->hasParameter($name)) {
            return $default;
        }

        return (bool) $container->getParameter($name);
    }

    private function getIntParameter(ContainerBuilder $container, string $name, int $default): int
    {
        if (!$container->hasParameter($name)) {
            return $default;
        }

        $value = $container->getParameter($name);

        return is_numeric($value) ? (int) $value : $default;
    }

    private function getStringParameter(ContainerBuilder $container, string $name, ?string $default): ?string
    {
        if (!$container->hasParameter($name)) {
            return $default;
        }

        $value = $container->getParameter($name);

        return \is_string($value) ? $value : $default;
    }
}
