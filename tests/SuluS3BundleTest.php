<?php

declare(strict_types=1);

namespace KioraTech\SuluS3Bundle\Tests;

use KioraTech\SuluS3Bundle\DependencyInjection\Compiler\ReplaceFlysystemAdapterPass;
use KioraTech\SuluS3Bundle\DependencyInjection\Compiler\ReplaceStoragePass;
use KioraTech\SuluS3Bundle\DependencyInjection\SuluS3Extension;
use KioraTech\SuluS3Bundle\SuluS3Bundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[CoversClass(SuluS3Bundle::class)]
final class SuluS3BundleTest extends TestCase
{
    #[Test]
    public function buildAddsCompilerPasses(): void
    {
        $bundle = new SuluS3Bundle();
        $container = new ContainerBuilder();

        $bundle->build($container);

        $passes = $container->getCompilerPassConfig()->getBeforeOptimizationPasses();
        $passClasses = \array_map(static fn ($pass) => $pass::class, $passes);

        self::assertContains(ReplaceFlysystemAdapterPass::class, $passClasses);
        self::assertContains(ReplaceStoragePass::class, $passClasses);
    }

    #[Test]
    public function getContainerExtensionReturnsCorrectExtension(): void
    {
        $bundle = new SuluS3Bundle();

        $extension = $bundle->getContainerExtension();

        self::assertInstanceOf(SuluS3Extension::class, $extension);
    }
}
