<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Functional;

use ChangeGuard\ChangeGuardBundle;
use ChangeGuard\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

// Booting compiles the bundle's service definitions without instantiating them: only the bundle's own code runs.
#[CoversClass(ChangeGuardBundle::class)]
final class BundleBootTest extends TestCase
{
    /** @var list<TestKernel> */
    private array $kernels = [];

    private mixed $exceptionHandler = null;

    protected function setUp(): void
    {
        $this->exceptionHandler = self::currentExceptionHandler();
    }

    protected function tearDown(): void
    {
        foreach ($this->kernels as $kernel) {
            $kernel->shutdown();
            $kernel->removeTempDir();
        }
        $this->kernels = [];

        // Some Symfony versions leave the ErrorHandler's exception handler registered after boot.
        while (null !== ($handler = self::currentExceptionHandler()) && $handler !== $this->exceptionHandler) {
            restore_exception_handler();
        }
    }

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

    private function bootKernel(): TestKernel
    {
        $kernel = new TestKernel('test', true);
        $this->kernels[] = $kernel;
        $kernel->boot();

        return $kernel;
    }

    private static function currentExceptionHandler(): ?callable
    {
        $handler = set_exception_handler(null);
        restore_exception_handler();

        return $handler;
    }
}
