<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Functional;

use ChangeGuard\ChangeGuardBundle;
use ChangeGuard\Routing\Snapshot\AliasEntry;
use ChangeGuard\Routing\Snapshot\ControllerReference;
use ChangeGuard\Routing\Snapshot\HttpMethods;
use ChangeGuard\Routing\Snapshot\RouteEntry;
use ChangeGuard\Routing\Snapshot\RouteSnapshot;
use ChangeGuard\Routing\Snapshot\RouteSnapshotCollector;
use ChangeGuard\Routing\Snapshot\RouteSnapshotFactory;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonEncoder;
use ChangeGuard\Tests\Fixtures\FixtureController;
use ChangeGuard\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RouteSnapshotCollector::class)]
#[UsesClass(ChangeGuardBundle::class)]
#[UsesClass(RouteSnapshotFactory::class)]
#[UsesClass(RouteSnapshotJsonEncoder::class)]
#[UsesClass(RouteSnapshot::class)]
#[UsesClass(RouteEntry::class)]
#[UsesClass(AliasEntry::class)]
#[UsesClass(HttpMethods::class)]
#[UsesClass(ControllerReference::class)]
final class RouteSnapshotCaptureTest extends TestCase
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

    public function testCapturesTheKernelRoutesAndAliases(): void
    {
        $snapshot = json_decode($this->captureFromNewKernel(), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($snapshot);
        self::assertSame('change-guard.routes', $snapshot['format']);
        self::assertSame(1, $snapshot['version']);
        self::assertSame([
            'fixture_invoke' => [
                'path' => '/fixture',
                'methods' => ['restricted' => false],
                'controller' => ['status' => 'known', 'identifier' => FixtureController::class],
            ],
            'fixture_show' => [
                'path' => '/fixture/{id}',
                'methods' => ['restricted' => true, 'allowed' => ['GET']],
                'controller' => ['status' => 'known', 'identifier' => FixtureController::class.'::show'],
            ],
            'fixture_submit' => [
                'path' => '/fixture/submit',
                'methods' => ['restricted' => true, 'allowed' => ['POST', 'PUT']],
                'controller' => ['status' => 'known', 'identifier' => FixtureController::class.'::show'],
            ],
        ], $snapshot['routes']);
        self::assertSame(['fixture_legacy' => ['target' => 'fixture_show', 'target_registered' => true]], $snapshot['aliases']);
        self::assertSame(['fixture_show', 'fixture_invoke', 'fixture_submit'], $snapshot['precedence']);
    }

    public function testOutputIsByteIdenticalAcrossCapturesAndKernels(): void
    {
        $kernel = $this->bootKernel();
        $first = $this->capture($kernel);

        self::assertSame($first, $this->capture($kernel));
        self::assertSame($first, $this->captureFromNewKernel());
    }

    public function testSecretLookingFixtureValuesAreNotExported(): void
    {
        $json = $this->captureFromNewKernel();

        self::assertStringNotContainsString('SECRET', $json);
        self::assertStringNotContainsString('api_key', $json);
    }

    private function captureFromNewKernel(): string
    {
        return $this->capture($this->bootKernel());
    }

    private function capture(TestKernel $kernel): string
    {
        $container = $kernel->getContainer();
        $collector = $container->get('test.change_guard.route_snapshot_collector');
        $encoder = $container->get('test.change_guard.route_snapshot_json_encoder');
        self::assertInstanceOf(RouteSnapshotCollector::class, $collector);
        self::assertInstanceOf(RouteSnapshotJsonEncoder::class, $encoder);

        return $encoder->encode($collector->collect());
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
