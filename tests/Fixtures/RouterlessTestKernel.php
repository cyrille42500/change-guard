<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Fixtures;

use ChangeGuard\ChangeGuardBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;

/**
 * A kernel whose FrameworkBundle has routing disabled, so no "router" service exists.
 */
final class RouterlessTestKernel extends Kernel
{
    private readonly string $tempDir;

    public function __construct(string $environment, bool $debug)
    {
        parent::__construct($environment, $debug);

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

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(static function (ContainerBuilder $container): void {
            // framework.router is disabled unless configured, on every supported FrameworkBundle version.
            $container->loadFromExtension('framework', [
                'test' => true,
                'secret' => 'change-guard-test',
            ]);
        });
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

    public function removeTempDir(): void
    {
        (new Filesystem())->remove($this->tempDir);
    }
}
