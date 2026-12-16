<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Fixtures;

use ChangeGuard\ChangeGuardBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    private readonly string $tempDir;

    public function __construct(string $environment, bool $debug)
    {
        parent::__construct($environment, $debug);

        // A private directory per kernel: concurrent test processes or checkouts never share or delete
        // each other's generated container, and teardown only removes the directory this kernel created.
        $tempDir = sys_get_temp_dir().'/change-guard-tests-'.bin2hex(random_bytes(8));
        if (!mkdir($tempDir, 0o700)) {
            throw new \RuntimeException(\sprintf('Unable to create the test kernel directory "%s".', $tempDir));
        }
        $this->tempDir = $tempDir;
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new ChangeGuardBundle();
    }

    public function getProjectDir(): string
    {
        return $this->tempDir;
    }

    public function getCacheDir(): string
    {
        return $this->tempDir.'/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return $this->tempDir.'/log';
    }

    public function getTempDir(): string
    {
        return $this->tempDir;
    }

    public function removeTempDir(): void
    {
        (new Filesystem())->remove($this->tempDir);
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test' => true,
            'secret' => 'change-guard-test',
        ]);
    }
}
