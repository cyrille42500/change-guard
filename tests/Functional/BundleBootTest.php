<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Functional;

use ChangeGuard\ChangeGuardBundle;
use ChangeGuard\Tests\Fixtures\KernelLifecycle;
use ChangeGuard\Tests\Fixtures\RouterlessTestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

// Booting compiles the bundle's service definitions without instantiating them: only the bundle's own code runs.
#[CoversClass(ChangeGuardBundle::class)]
final class BundleBootTest extends TestCase
{
    use KernelLifecycle;

    public function testBundleBootsInKernel(): void
    {
        $kernel = $this->bootKernel();

        self::assertArrayHasKey('ChangeGuardBundle', $kernel->getBundles());
        self::assertInstanceOf(ChangeGuardBundle::class, $kernel->getBundle('ChangeGuardBundle'));
    }

    public function testExtensionAliasIsChangeGuard(): void
    {
        $kernel = $this->bootKernel();

        $extension = $kernel->getBundle('ChangeGuardBundle')->getContainerExtension();

        self::assertNotNull($extension);
        self::assertSame('change_guard', $extension->getAlias());
    }

    public function testKernelsUseDistinctPrivateDirectoriesAndCleanUpOnlyTheirOwn(): void
    {
        $first = $this->bootKernel();
        $second = $this->bootKernel();

        self::assertNotSame($first->getTempDir(), $second->getTempDir());
        self::assertSame(0o700, fileperms($first->getTempDir()) & 0o777);
        self::assertStringStartsWith($first->getTempDir().'/', $first->getCacheDir());
        self::assertStringStartsWith($first->getTempDir().'/', $first->getLogDir());

        $first->shutdown();
        $first->removeTempDir();

        self::assertDirectoryDoesNotExist($first->getTempDir());
        self::assertDirectoryExists($second->getCacheDir());
    }

    public function testKernelWithoutRouterFailsWithTheRouterRequirement(): void
    {
        $kernel = $this->trackKernel(new RouterlessTestKernel('test', true));

        try {
            $kernel->boot();
            self::fail('A kernel without the "router" service should not boot.');
        } catch (\LogicException $exception) {
            self::assertSame('ChangeGuardBundle requires the "router" service: enable FrameworkBundle with routing (framework.router), or register a "router" service implementing Symfony\Component\Routing\RouterInterface.', $exception->getMessage());
        }

        $directory = $kernel->getProjectDir();
        self::assertDirectoryExists($directory);
        $this->tearDownKernels();
        self::assertDirectoryDoesNotExist($directory);
    }
}
