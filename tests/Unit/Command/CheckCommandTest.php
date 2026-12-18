<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Command;

use ChangeGuard\Command\CheckCommand;
use ChangeGuard\Console\ConsoleText;
use ChangeGuard\Console\RouteComparisonRenderer;
use ChangeGuard\File\BaselineFileReader;
use ChangeGuard\File\LocalPath;
use ChangeGuard\Routing\Comparison\AliasResolver;
use ChangeGuard\Routing\Comparison\RouteSnapshotComparator;
use ChangeGuard\Routing\Snapshot\JsonDuplicateMemberDetector;
use ChangeGuard\Routing\Snapshot\RouteSnapshot;
use ChangeGuard\Routing\Snapshot\RouteSnapshotCollector;
use ChangeGuard\Routing\Snapshot\RouteSnapshotFactory;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonDecoder;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonEncoder;
use ChangeGuard\Tests\Fixtures\StubRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(CheckCommand::class)]
#[UsesClass(ConsoleText::class)]
#[UsesClass(RouteComparisonRenderer::class)]
#[UsesClass(BaselineFileReader::class)]
#[UsesClass(LocalPath::class)]
#[UsesClass(AliasResolver::class)]
#[UsesClass(RouteSnapshotComparator::class)]
#[UsesClass(JsonDuplicateMemberDetector::class)]
#[UsesClass(RouteSnapshot::class)]
#[UsesClass(RouteSnapshotCollector::class)]
#[UsesClass(RouteSnapshotFactory::class)]
#[UsesClass(RouteSnapshotJsonDecoder::class)]
#[UsesClass(RouteSnapshotJsonEncoder::class)]
final class CheckCommandTest extends TestCase
{
    /** The snapshot of an application without routes, as the encoder writes it. */
    private const string EMPTY_BASELINE = <<<'JSON'
        {
            "format": "change-guard.routes",
            "version": 1,
            "not_captured": ["condition", "defaults", "host", "options", "requirements", "schemes"],
            "routes": {},
            "aliases": {},
            "precedence": []
        }
        JSON;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/change-guard-command-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0o700);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testCollectionFailureExitsTwoWithTheEscapedReasonAndNoReport(): void
    {
        $file = $this->directory.'/baseline.json';
        file_put_contents($file, self::EMPTY_BASELINE);
        $router = new StubRouter(new \RuntimeException("Routes cannot be loaded <error>x</error>\n\e[31m"));
        $command = new CheckCommand(
            new BaselineFileReader(),
            new RouteSnapshotJsonDecoder(),
            new RouteSnapshotCollector($router, new RouteSnapshotFactory()),
            new RouteSnapshotComparator(new AliasResolver()),
            new RouteComparisonRenderer(),
            'test',
        );
        $tester = new CommandTester($command);

        $tester->execute(['file' => $file], ['capture_stderr_separately' => true]);

        self::assertSame(CheckCommand::EXIT_ERROR, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame("Error: the current routes cannot be collected: Routes cannot be loaded <error>x</error>\\u000a\\u001b[31m\n", $tester->getErrorOutput());
    }
}
