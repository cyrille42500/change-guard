<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Functional;

use ChangeGuard\ChangeGuardBundle;
use ChangeGuard\Command\CheckCommand;
use ChangeGuard\Command\SnapshotCommand;
use ChangeGuard\Console\ConsoleText;
use ChangeGuard\Console\RouteComparisonRenderer;
use ChangeGuard\File\AtomicFileWriter;
use ChangeGuard\File\BaselineFileReader;
use ChangeGuard\File\FileOperationException;
use ChangeGuard\File\LocalPath;
use ChangeGuard\Routing\Comparison\AliasResolution;
use ChangeGuard\Routing\Comparison\AliasResolver;
use ChangeGuard\Routing\Comparison\Finding;
use ChangeGuard\Routing\Comparison\Notice;
use ChangeGuard\Routing\Comparison\RouteComparisonReport;
use ChangeGuard\Routing\Comparison\RouteSnapshotComparator;
use ChangeGuard\Routing\Comparison\Severity;
use ChangeGuard\Routing\Snapshot\AliasEntry;
use ChangeGuard\Routing\Snapshot\ControllerReference;
use ChangeGuard\Routing\Snapshot\HttpMethods;
use ChangeGuard\Routing\Snapshot\InvalidRouteSnapshotException;
use ChangeGuard\Routing\Snapshot\JsonDuplicateMemberDetector;
use ChangeGuard\Routing\Snapshot\RouteEntry;
use ChangeGuard\Routing\Snapshot\RouteSnapshot;
use ChangeGuard\Routing\Snapshot\RouteSnapshotCollector;
use ChangeGuard\Routing\Snapshot\RouteSnapshotFactory;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonDecoder;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonEncoder;
use ChangeGuard\Tests\Fixtures\BufferedConsoleOutput;
use ChangeGuard\Tests\Fixtures\FixtureController;
use ChangeGuard\Tests\Fixtures\KernelLifecycle;
use ChangeGuard\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(CheckCommand::class)]
#[UsesClass(SnapshotCommand::class)]
#[UsesClass(ChangeGuardBundle::class)]
#[UsesClass(ConsoleText::class)]
#[UsesClass(RouteComparisonRenderer::class)]
#[UsesClass(AtomicFileWriter::class)]
#[UsesClass(BaselineFileReader::class)]
#[UsesClass(FileOperationException::class)]
#[UsesClass(LocalPath::class)]
#[UsesClass(AliasResolution::class)]
#[UsesClass(AliasResolver::class)]
#[UsesClass(Finding::class)]
#[UsesClass(Notice::class)]
#[UsesClass(RouteComparisonReport::class)]
#[UsesClass(RouteSnapshotComparator::class)]
#[UsesClass(Severity::class)]
#[UsesClass(AliasEntry::class)]
#[UsesClass(ControllerReference::class)]
#[UsesClass(HttpMethods::class)]
#[UsesClass(InvalidRouteSnapshotException::class)]
#[UsesClass(JsonDuplicateMemberDetector::class)]
#[UsesClass(RouteEntry::class)]
#[UsesClass(RouteSnapshot::class)]
#[UsesClass(RouteSnapshotCollector::class)]
#[UsesClass(RouteSnapshotFactory::class)]
#[UsesClass(RouteSnapshotJsonDecoder::class)]
#[UsesClass(RouteSnapshotJsonEncoder::class)]
final class CheckCommandTest extends TestCase
{
    use KernelLifecycle;

    private const string LIMITATIONS_AND_EMPTY_SUMMARY = <<<'TXT'

        Limitations (not verified):
          - Route precedence and shadowing are not compared.
          - Host, schemes, requirements, condition, defaults and options are not compared.
          - GET and HEAD are compared with the semantics of Symfony's default URL matchers; a custom matcher may differ.
          - Findings describe changes between recorded route contracts, not runtime or matching equivalence.

        TXT;

    private Application $application;

    private string $baseline;

    protected function setUp(): void
    {
        $kernel = $this->trackKernel(new TestKernel('test', true));
        $this->application = new Application($kernel);
        $this->baseline = $kernel->getTempDir().'/baseline.json';

        $snapshot = new CommandTester($this->application->find('change-guard:snapshot'));
        $snapshot->execute(['file' => $this->baseline]);
        self::assertSame(SnapshotCommand::EXIT_OK, $snapshot->getStatusCode());
    }

    public function testBaselineOfTheSameKernelReportsNoChange(): void
    {
        $tester = $this->check($this->baseline);

        self::assertSame(CheckCommand::EXIT_OK, $tester->getStatusCode());
        self::assertSame(\sprintf(<<<'TXT'
            Route contract check of baseline "%s" against environment "test"

            Findings:
              No route contract change detected.

            TXT, $this->baseline).self::LIMITATIONS_AND_EMPTY_SUMMARY.<<<'TXT'

            Summary: 0 breaking, 0 warning, 0 info, 0 notices.

            TXT, $tester->getDisplay());
        self::assertSame('', $tester->getErrorOutput());
    }

    public function testChangedPathAndNewRouteExitZeroWithTheirFindings(): void
    {
        $this->editBaseline(static function (\stdClass $document): void {
            self::route($document, 'fixture_show')->path = '/old/{id}';
            unset(self::routes($document)->fixture_invoke);
            $document->precedence = ['fixture_show', 'fixture_submit'];
        });

        $tester = $this->check($this->baseline);

        self::assertSame(CheckCommand::EXIT_OK, $tester->getStatusCode());
        self::assertStringContainsString(<<<'TXT'
            Findings:
              [INFO] ROUTE_001 "fixture_invoke": Route added.
                  after: "/fixture"
              [WARNING] ROUTE_003 "fixture_show": Path changed.
                  before: "/old/{id}"
                  after: "/fixture/{id}"

            TXT, $tester->getDisplay());
        self::assertStringContainsString('Summary: 0 breaking, 1 warning, 1 info, 0 notices.', $tester->getDisplay());
    }

    public function testRemovedRouteAndLostMethodExitOne(): void
    {
        $this->editBaseline(static function (\stdClass $document): void {
            self::routes($document)->legacy_export = (object) [
                'path' => '/legacy/export',
                'methods' => (object) ['restricted' => false],
                'controller' => (object) ['status' => 'absent'],
            ];
            $document->precedence = [...self::precedence($document), 'legacy_export'];
            self::route($document, 'fixture_submit')->methods = (object) ['restricted' => true, 'allowed' => ['DELETE', 'POST', 'PUT']];
        });

        $tester = $this->check($this->baseline);

        self::assertSame(CheckCommand::EXIT_BREAKING, $tester->getStatusCode());
        self::assertStringContainsString(<<<'TXT'
            Findings:
              [BREAKING] ROUTE_004 "fixture_submit": Method DELETE is no longer accepted.
                  before: "DELETE"
              [BREAKING] ROUTE_002 "legacy_export": Name no longer resolves to a route.
                  before: "legacy_export"

            TXT, $tester->getDisplay());
        self::assertStringContainsString('Summary: 2 breaking, 0 warning, 0 info, 0 notices.', $tester->getDisplay());
        self::assertSame('', $tester->getErrorOutput());
    }

    public function testNoticesOnlyExitZero(): void
    {
        $this->editBaseline(static function (\stdClass $document): void {
            self::route($document, 'fixture_show')->controller = (object) ['status' => 'unsupported', 'kind' => 'closure'];
        });

        $tester = $this->check($this->baseline);

        self::assertSame(CheckCommand::EXIT_OK, $tester->getStatusCode());
        self::assertStringContainsString(<<<'TXT'
            Findings:
              No route contract change detected.

            Notices:
              CONTROLLER_UNVERIFIABLE (1):
                "fixture_show": The controller cannot be compared: it is recorded as unsupported (closure) in the baseline and known in the current snapshot.

            TXT, $tester->getDisplay());
        self::assertStringContainsString('Summary: 0 breaking, 0 warning, 0 info, 1 notice.', $tester->getDisplay());
        self::assertSame('', $tester->getErrorOutput());
    }

    public function testChangedKnownControllerIsAWarningAndExitsZero(): void
    {
        $this->editBaseline(static function (\stdClass $document): void {
            self::route($document, 'fixture_submit')->controller = (object) ['status' => 'known', 'identifier' => 'App\\Controller\\OldController::submit'];
        });

        $tester = $this->check($this->baseline);

        self::assertSame(CheckCommand::EXIT_OK, $tester->getStatusCode());
        self::assertStringContainsString(\sprintf(<<<'TXT'
              [WARNING] ROUTE_005 "fixture_submit": Controller changed.
                  before: "App\\Controller\\OldController::submit"
                  after: "%s::show"

            TXT, str_replace('\\', '\\\\', FixtureController::class)), $tester->getDisplay());
        self::assertStringContainsString('Summary: 0 breaking, 1 warning, 0 info, 0 notices.', $tester->getDisplay());
    }

    public function testErrorIsShownUnderQuiet(): void
    {
        $tester = new CommandTester($this->application->find('change-guard:check'));
        $tester->execute(['file' => $this->baseline.'.missing'], ['capture_stderr_separately' => true, 'verbosity' => OutputInterface::VERBOSITY_QUIET]);

        self::assertSame(CheckCommand::EXIT_ERROR, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame(\sprintf("Error: the baseline file \"%s.missing\" cannot be read: it does not exist.\n", $this->baseline), $tester->getErrorOutput());
    }

    public function testReportIsSuppressedUnderQuietEvenWhenBreaking(): void
    {
        $this->editBaseline(static function (\stdClass $document): void {
            self::route($document, 'fixture_submit')->methods = (object) ['restricted' => true, 'allowed' => ['DELETE', 'POST', 'PUT']];
        });
        $tester = new CommandTester($this->application->find('change-guard:check'));
        $tester->execute(['file' => $this->baseline], ['capture_stderr_separately' => true, 'verbosity' => OutputInterface::VERBOSITY_QUIET]);

        self::assertSame(CheckCommand::EXIT_BREAKING, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame('', $tester->getErrorOutput());
    }

    public function testHostileRouteNameIsPrintedEscapedOnOneLine(): void
    {
        $this->editBaseline(static function (\stdClass $document): void {
            self::routes($document)->{"<error>evil</error>\nnext\e[31m"} = (object) [
                'path' => '/evil',
                'methods' => (object) ['restricted' => false],
                'controller' => (object) ['status' => 'absent'],
            ];
            $document->precedence = [...self::precedence($document), "<error>evil</error>\nnext\e[31m"];
        });

        $tester = new CommandTester($this->application->find('change-guard:check'));
        $tester->execute(['file' => $this->baseline], ['capture_stderr_separately' => true, 'decorated' => true]);

        self::assertSame(CheckCommand::EXIT_BREAKING, $tester->getStatusCode());
        self::assertStringContainsString("  [BREAKING] ROUTE_002 \"<error>evil</error>\\u000anext\\u001b[31m\": Name no longer resolves to a route.\n", $tester->getDisplay());
        self::assertStringNotContainsString("\e", $tester->getDisplay());
    }

    public function testOutputIsIdenticalAcrossRuns(): void
    {
        $this->editBaseline(static function (\stdClass $document): void {
            self::route($document, 'fixture_show')->path = '/old/{id}';
        });

        self::assertSame($this->check($this->baseline)->getDisplay(), $this->check($this->baseline)->getDisplay());
    }

    /**
     * @return iterable<string, array{\Closure(string): string, string}>
     */
    public static function invalidBaselines(): iterable
    {
        yield 'missing file' => [
            static fn (string $path): string => $path.'.missing',
            'the baseline file "%s.missing" cannot be read: it does not exist.',
        ];
        yield 'directory' => [
            static fn (string $path): string => \dirname($path),
            'the baseline file "%dir" cannot be read: it is not a regular file.',
        ];
        yield 'empty file' => [
            static fn (string $path): string => self::write($path, ''),
            'the baseline file "%s" cannot be read: it is empty.',
        ];
        yield 'over the size cap' => [
            static fn (string $path): string => self::write($path, str_repeat(' ', BaselineFileReader::MAX_BYTES + 1)),
            'the baseline file "%s" cannot be read: it is larger than the 16 MiB limit.',
        ];
        yield 'remote path' => [
            static fn (string $path): string => 'http://example.invalid/baseline.json',
            'the baseline file "http://example.invalid/baseline.json" cannot be read: only local file paths are supported.',
        ];
        yield 'invalid JSON' => [
            static fn (string $path): string => self::write($path, '{"format": "BASELINE-SECRET'),
            'the baseline file "%s" is refused. Invalid route snapshot at $: not valid JSON.',
        ];
        yield 'version 2' => [
            static fn (string $path): string => self::write($path, (string) preg_replace('/"version": 1/', '"version": 2', (string) file_get_contents($path))),
            'the baseline file "%s" is refused. Invalid route snapshot at version: must be the integer 1.',
        ];
        yield 'unexpected field' => [
            static fn (string $path): string => self::write($path, (string) preg_replace('/^\{/', '{"extra": "BASELINE-SECRET",', (string) file_get_contents($path))),
            'the baseline file "%s" is refused. Invalid route snapshot at "extra": is not allowed.',
        ];
    }

    /**
     * @param \Closure(string): string $prepare
     */
    #[DataProvider('invalidBaselines')]
    public function testInvalidBaselineExitsTwoWithoutAReport(\Closure $prepare, string $error): void
    {
        $path = $prepare($this->baseline);

        $tester = $this->check($path);

        self::assertSame(CheckCommand::EXIT_ERROR, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame('Error: '.strtr($error, ['%s' => $this->baseline, '%dir' => \dirname($this->baseline)])."\n", $tester->getErrorOutput());
        self::assertStringNotContainsString('SECRET', $tester->getErrorOutput());
    }

    public function testHostileKeyInARefusedBaselineIsEscaped(): void
    {
        self::write($this->baseline, (string) preg_replace('/^\{/', "{\"<error>\\u001b\u{202E}\": 1,", (string) file_get_contents($this->baseline)));

        $tester = $this->check($this->baseline);

        self::assertSame(CheckCommand::EXIT_ERROR, $tester->getStatusCode());
        self::assertSame(\sprintf("Error: the baseline file \"%s\" is refused. Invalid route snapshot at \"<error>\\u001b\\u202e\": is not allowed.\n", $this->baseline), $tester->getErrorOutput());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidInputs(): iterable
    {
        yield 'missing file argument' => [[], 'Not enough arguments (missing: "file").'];
        yield 'unknown option' => [['file' => 'baseline.json', '--bogus' => true], 'The "--bogus" option does not exist.'];
        yield 'extra argument' => [['file' => 'baseline.json', 'extra' => 'value'], 'The "extra" argument does not exist.'];
    }

    /**
     * @param array<string, mixed> $parameters
     */
    #[DataProvider('invalidInputs')]
    public function testInvalidInputThroughTheApplicationExitsTwo(array $parameters, string $error): void
    {
        // A kernel booted inside the run, so its logger follows the run's verbosity.
        $application = new Application($this->trackKernel(new TestKernel('test', true)));
        $application->setAutoExit(false);
        $application->setCatchExceptions(true);
        $tester = new ApplicationTester($application);

        $tester->run(['command' => 'change-guard:check', ...$parameters], ['capture_stderr_separately' => true, 'decorated' => false]);

        self::assertSame(CheckCommand::EXIT_ERROR, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame("Error: {$error}\nUsage: change-guard:check <file>\n", $tester->getErrorOutput());
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function invalidArgv(): iterable
    {
        yield 'missing file argument' => [[], 'Not enough arguments (missing: "file").'];
        yield 'too many arguments' => [['a.json', 'b.json'], 'Too many arguments to "change-guard:check" command, expected arguments "file".'];
        yield 'unknown long option' => [['a.json', '--bogus'], 'The "--bogus" option does not exist.'];
        yield 'unknown short option' => [['a.json', '-x'], 'The "-x" option does not exist.'];
        yield 'missing file argument under --quiet' => [['--quiet'], 'Not enough arguments (missing: "file").'];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('invalidArgv')]
    public function testInvalidCommandLineExitsTwo(array $arguments, string $error): void
    {
        $application = new Application($this->trackKernel(new TestKernel('test', true)));
        $application->setAutoExit(false);
        $output = new BufferedConsoleOutput();

        $code = $output->runCommandLine($application, ['change-guard:check', ...$arguments]);

        self::assertSame(CheckCommand::EXIT_ERROR, $code);
        self::assertSame('', $output->fetch());
        self::assertSame("Error: {$error}\nUsage: change-guard:check <file>\n", $output->fetchErrors());
    }

    private function check(string $path): CommandTester
    {
        $tester = new CommandTester($this->application->find('change-guard:check'));
        $tester->execute(['file' => $path], ['capture_stderr_separately' => true, 'decorated' => false]);

        return $tester;
    }

    /**
     * @param \Closure(\stdClass): void $edit
     */
    private function editBaseline(\Closure $edit): void
    {
        $document = json_decode((string) file_get_contents($this->baseline), false, flags: \JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $document);
        $edit($document);
        self::write($this->baseline, json_encode($document, \JSON_THROW_ON_ERROR));
    }

    private static function routes(\stdClass $document): \stdClass
    {
        self::assertInstanceOf(\stdClass::class, $document->routes);

        return $document->routes;
    }

    /**
     * @return array<mixed>
     */
    private static function precedence(\stdClass $document): array
    {
        self::assertIsArray($document->precedence);

        return $document->precedence;
    }

    private static function route(\stdClass $document, string $name): \stdClass
    {
        $route = self::routes($document)->{$name};
        self::assertInstanceOf(\stdClass::class, $route);

        return $route;
    }

    private static function write(string $path, string $content): string
    {
        file_put_contents($path, $content);

        return $path;
    }
}
