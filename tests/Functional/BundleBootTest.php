<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Functional;

use ChangeGuard\ChangeGuardBundle;
use ChangeGuard\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class BundleBootTest extends TestCase
{
    private ?TestKernel $kernel = null;

    private mixed $exceptionHandler = null;

    protected function setUp(): void
    {
        $this->exceptionHandler = self::currentExceptionHandler();
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
        (new Filesystem())->remove(TestKernel::tempDir());

        // Some Symfony versions leave the ErrorHandler's exception handler registered after boot.
        while (null !== ($handler = self::currentExceptionHandler()) && $handler !== $this->exceptionHandler) {
            restore_exception_handler();
        }
    }

    public function testBundleBootsInKernel(): void
    {
        $this->kernel = new TestKernel('test', true);
        $this->kernel->boot();

        self::assertArrayHasKey('ChangeGuardBundle', $this->kernel->getBundles());
        self::assertInstanceOf(ChangeGuardBundle::class, $this->kernel->getBundle('ChangeGuardBundle'));
    }

    public function testExtensionIsLoaded(): void
    {
        $this->kernel = new TestKernel('test', true);
        $this->kernel->boot();

        $extension = $this->kernel->getBundle('ChangeGuardBundle')->getContainerExtension();

        self::assertNotNull($extension);
        self::assertSame('change_guard', $extension->getAlias());
    }

    private static function currentExceptionHandler(): ?callable
    {
        $handler = set_exception_handler(null);
        restore_exception_handler();

        return $handler;
    }
}
