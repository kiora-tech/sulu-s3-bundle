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
use Sulu\Bundle\MediaBundle\DependencyInjection\FlysystemCompilerPass;
use Sulu\Bundle\MediaBundle\SuluMediaBundle;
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

        $passClasses = $this->passClasses($container);

        self::assertContains(ReplaceFlysystemAdapterPass::class, $passClasses);
        self::assertContains(ReplaceStoragePass::class, $passClasses);
    }

    #[Test]
    public function theAdapterIsReplacedBeforeSuluInspectsIt(): void
    {
        // Sulu's FlysystemCompilerPass reads the adapter definition to decide
        // whether media are stored locally, so ours has to run first.
        $container = new ContainerBuilder();
        (new SuluMediaBundle())->build($container);
        (new SuluS3Bundle())->build($container);

        $passClasses = $this->passClasses($container);

        self::assertLessThan(
            array_search(FlysystemCompilerPass::class, $passClasses, true),
            array_search(ReplaceFlysystemAdapterPass::class, $passClasses, true),
        );
    }

    #[Test]
    public function theAdapterPassRunsBeforeTheStoragePass(): void
    {
        $container = new ContainerBuilder();
        (new SuluS3Bundle())->build($container);

        $passClasses = $this->passClasses($container);

        self::assertLessThan(
            array_search(ReplaceStoragePass::class, $passClasses, true),
            array_search(ReplaceFlysystemAdapterPass::class, $passClasses, true),
        );
    }

    #[Test]
    public function getContainerExtensionReturnsCorrectExtension(): void
    {
        $bundle = new SuluS3Bundle();

        $extension = $bundle->getContainerExtension();

        self::assertInstanceOf(SuluS3Extension::class, $extension);
    }

    #[Test]
    public function theBundlePathPointsAtTheRepositoryRootSoConfigIsFound(): void
    {
        $bundle = new SuluS3Bundle();

        self::assertFileExists($bundle->getPath().'/config/services.yaml');
    }

    /**
     * @return list<class-string>
     */
    private function passClasses(ContainerBuilder $container): array
    {
        return array_values(array_map(
            static fn (object $pass): string => $pass::class,
            $container->getCompilerPassConfig()->getBeforeOptimizationPasses(),
        ));
    }
}
