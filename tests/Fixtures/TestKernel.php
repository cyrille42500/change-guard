<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Fixtures;

use ChangeGuard\ChangeGuardBundle;
use ChangeGuard\Routing\Comparison\RouteSnapshotComparator;
use ChangeGuard\Routing\Snapshot\RouteSnapshotCollector;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonDecoder;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonEncoder;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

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

        // Test-only public aliases: they keep the bundle's private services and let tests fetch them.
        $services = $container->services();
        $services->alias('test.change_guard.route_snapshot_collector', RouteSnapshotCollector::class)->public();
        $services->alias('test.change_guard.route_snapshot_json_encoder', RouteSnapshotJsonEncoder::class)->public();
        $services->alias('test.change_guard.route_snapshot_json_decoder', RouteSnapshotJsonDecoder::class)->public();
        $services->alias('test.change_guard.route_snapshot_comparator', RouteSnapshotComparator::class)->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('fixture_show', '/fixture/{id}')
            ->controller([FixtureController::class, 'show'])
            ->methods(['GET'])
            ->requirements(['id' => '\d+|FIXTURE-REQUIREMENT-SECRET']);
        $routes->add('fixture_invoke', '/fixture')
            ->controller(FixtureController::class);
        $routes->add('fixture_submit', '/fixture/submit')
            ->controller(FixtureController::class.'::show')
            ->methods(['post', 'PUT', 'put'])
            ->defaults(['api_key' => 'FIXTURE-DEFAULT-SECRET'])
            ->options(['token' => 'FIXTURE-OPTION-SECRET']);
        $routes->alias('fixture_legacy', 'fixture_show');
    }
}
