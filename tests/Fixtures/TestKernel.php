<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Fixtures;

use ChangeGuard\ChangeGuardBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new ChangeGuardBundle();
    }

    public function getProjectDir(): string
    {
        return self::tempDir();
    }

    public function getCacheDir(): string
    {
        return self::tempDir().'/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return self::tempDir().'/log';
    }

    public static function tempDir(): string
    {
        return sys_get_temp_dir().'/change-guard-tests';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test' => true,
            'secret' => 'change-guard-test',
        ]);
    }
}
