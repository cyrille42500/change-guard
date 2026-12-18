<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Functional;

use ChangeGuard\ChangeGuardBundle;
use ChangeGuard\Routing\Comparison\AliasResolution;
use ChangeGuard\Routing\Comparison\AliasResolver;
use ChangeGuard\Routing\Comparison\Finding;
use ChangeGuard\Routing\Comparison\RouteComparisonReport;
use ChangeGuard\Routing\Comparison\RouteSnapshotComparator;
use ChangeGuard\Routing\Comparison\Severity;
use ChangeGuard\Routing\Snapshot\AliasEntry;
use ChangeGuard\Routing\Snapshot\ControllerReference;
use ChangeGuard\Routing\Snapshot\HttpMethods;
use ChangeGuard\Routing\Snapshot\JsonDuplicateMemberDetector;
use ChangeGuard\Routing\Snapshot\RouteEntry;
use ChangeGuard\Routing\Snapshot\RouteSnapshot;
use ChangeGuard\Routing\Snapshot\RouteSnapshotCollector;
use ChangeGuard\Routing\Snapshot\RouteSnapshotFactory;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonDecoder;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonEncoder;
use ChangeGuard\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RouteSnapshotComparator::class)]
#[CoversClass(RouteSnapshotJsonDecoder::class)]
#[UsesClass(ChangeGuardBundle::class)]
#[UsesClass(RouteSnapshotCollector::class)]
#[UsesClass(RouteSnapshotFactory::class)]
#[UsesClass(RouteSnapshotJsonEncoder::class)]
#[UsesClass(JsonDuplicateMemberDetector::class)]
#[UsesClass(RouteSnapshot::class)]
#[UsesClass(RouteEntry::class)]
#[UsesClass(AliasEntry::class)]
#[UsesClass(HttpMethods::class)]
#[UsesClass(ControllerReference::class)]
#[UsesClass(AliasResolver::class)]
#[UsesClass(AliasResolution::class)]
#[UsesClass(RouteComparisonReport::class)]
#[UsesClass(Finding::class)]
#[UsesClass(Severity::class)]
final class RouteSnapshotComparisonTest extends TestCase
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

    public function testDecodedBaselineOfTheSameKernelHasNoFindings(): void
    {
        $kernel = $this->bootKernel();
        $baseline = $this->service($kernel, 'test.change_guard.route_snapshot_json_decoder', RouteSnapshotJsonDecoder::class)
            ->decode($this->encode($kernel, $this->capture($kernel)));

        $report = $this->compare($kernel, $baseline, $this->capture($this->bootKernel()));

        self::assertSame([], $report->findings);
        self::assertSame([], $report->notices);
        self::assertNotSame([], $report->limitations());
    }

    public function testSeededBaselineChangesAreReported(): void
    {
        $kernel = $this->bootKernel();
        $document = json_decode($this->encode($kernel, $this->capture($kernel)), false, flags: \JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $document);
        self::assertInstanceOf(\stdClass::class, $document->routes);
        self::assertInstanceOf(\stdClass::class, $document->routes->fixture_submit);
        self::assertInstanceOf(\stdClass::class, $document->routes->fixture_submit->methods);
        // The baseline did not have fixture_invoke yet and fixture_submit also accepted DELETE.
        unset($document->routes->fixture_invoke);
        $document->precedence = ['fixture_show', 'fixture_submit'];
        $document->routes->fixture_submit->methods->allowed = ['DELETE', 'POST', 'PUT'];

        $baseline = $this->service($kernel, 'test.change_guard.route_snapshot_json_decoder', RouteSnapshotJsonDecoder::class)
            ->decode(json_encode($document, \JSON_THROW_ON_ERROR));
        $report = $this->compare($kernel, $baseline, $this->capture($kernel));

        self::assertSame(
            [['ROUTE_001', 'fixture_invoke', null], ['ROUTE_004', 'fixture_submit', 'DELETE']],
            array_map(static fn (Finding $finding): array => [$finding->rule, $finding->name, $finding->before], $report->findings),
        );
        self::assertTrue($report->hasBreaking());
        self::assertSame([], $report->notices);
    }

    private function capture(TestKernel $kernel): RouteSnapshot
    {
        return $this->service($kernel, 'test.change_guard.route_snapshot_collector', RouteSnapshotCollector::class)->collect();
    }

    private function encode(TestKernel $kernel, RouteSnapshot $snapshot): string
    {
        return $this->service($kernel, 'test.change_guard.route_snapshot_json_encoder', RouteSnapshotJsonEncoder::class)->encode($snapshot);
    }

    private function compare(TestKernel $kernel, RouteSnapshot $baseline, RouteSnapshot $current): RouteComparisonReport
    {
        return $this->service($kernel, 'test.change_guard.route_snapshot_comparator', RouteSnapshotComparator::class)->compare($baseline, $current);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(TestKernel $kernel, string $id, string $class): object
    {
        $service = $kernel->getContainer()->get($id);
        self::assertInstanceOf($class, $service);

        return $service;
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
