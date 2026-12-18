<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Fixtures;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

/**
 * Boots test kernels and, after each test, shuts them down, removes their private directories and restores the
 * exception handler that booting may leave registered.
 */
trait KernelLifecycle
{
    /** @var list<TestKernel|RouterlessTestKernel> */
    private array $kernels = [];

    private mixed $exceptionHandler = null;

    #[Before]
    protected function rememberExceptionHandler(): void
    {
        $this->exceptionHandler = self::currentExceptionHandler();
    }

    #[After]
    protected function tearDownKernels(): void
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

    private function bootKernel(): TestKernel
    {
        $kernel = $this->trackKernel(new TestKernel('test', true));
        $kernel->boot();

        return $kernel;
    }

    /**
     * Registers a kernel for teardown before it boots, so that a failed boot still cleans up.
     *
     * @template T of TestKernel|RouterlessTestKernel
     *
     * @param T $kernel
     *
     * @return T
     */
    private function trackKernel(TestKernel|RouterlessTestKernel $kernel): TestKernel|RouterlessTestKernel
    {
        $this->kernels[] = $kernel;

        return $kernel;
    }

    private static function currentExceptionHandler(): ?callable
    {
        $handler = set_exception_handler(null);
        restore_exception_handler();

        return $handler;
    }
}
