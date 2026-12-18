<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Functional;

use ChangeGuard\ChangeGuardBundle;
use ChangeGuard\Command\SnapshotCommand;
use ChangeGuard\Console\ConsoleText;
use ChangeGuard\File\AtomicFileWriter;
use ChangeGuard\File\FileOperationException;
use ChangeGuard\File\LocalPath;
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
use ChangeGuard\Tests\Fixtures\BufferedConsoleOutput;
use ChangeGuard\Tests\Fixtures\KernelLifecycle;
use ChangeGuard\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(SnapshotCommand::class)]
#[UsesClass(ChangeGuardBundle::class)]
#[UsesClass(ConsoleText::class)]
#[UsesClass(AtomicFileWriter::class)]
#[UsesClass(FileOperationException::class)]
#[UsesClass(LocalPath::class)]
#[UsesClass(RouteSnapshotCollector::class)]
#[UsesClass(RouteSnapshotFactory::class)]
#[UsesClass(RouteSnapshotJsonEncoder::class)]
#[UsesClass(RouteSnapshotJsonDecoder::class)]
#[UsesClass(JsonDuplicateMemberDetector::class)]
#[UsesClass(RouteSnapshot::class)]
#[UsesClass(RouteEntry::class)]
#[UsesClass(AliasEntry::class)]
#[UsesClass(HttpMethods::class)]
#[UsesClass(ControllerReference::class)]
final class SnapshotCommandTest extends TestCase
{
    use KernelLifecycle;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = $this->trackKernel(new TestKernel('test', true))->getTempDir().'/output';
        mkdir($this->directory);
    }

    public function testBothCommandsAreRegistered(): void
    {
        $application = new Application($this->kernels[0]);

        self::assertTrue($application->has('change-guard:snapshot'));
        self::assertTrue($application->has('change-guard:check'));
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
        $application = new Application($this->kernels[0]);
        $application->setAutoExit(false);
        $application->setCatchExceptions(true);
        $tester = new ApplicationTester($application);

        $tester->run(['command' => 'change-guard:snapshot', ...$parameters], ['capture_stderr_separately' => true, 'decorated' => false]);

        self::assertSame(SnapshotCommand::EXIT_ERROR, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame("Error: {$error}\nUsage: change-guard:snapshot <file>\n", $tester->getErrorOutput());
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function invalidArgv(): iterable
    {
        yield 'missing file argument' => [[], 'Not enough arguments (missing: "file").'];
        yield 'too many arguments' => [['a.json', 'b.json'], 'Too many arguments to "change-guard:snapshot" command, expected arguments "file".'];
        yield 'unknown long option' => [['a.json', '--bogus'], 'The "--bogus" option does not exist.'];
        yield 'unknown short option' => [['a.json', '-x'], 'The "-x" option does not exist.'];
        yield 'missing file argument under -q' => [['-q'], 'Not enough arguments (missing: "file").'];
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

        $code = $output->runCommandLine($application, ['change-guard:snapshot', ...$arguments]);

        self::assertSame(SnapshotCommand::EXIT_ERROR, $code);
        self::assertSame('', $output->fetch());
        self::assertSame("Error: {$error}\nUsage: change-guard:snapshot <file>\n", $output->fetchErrors());
    }

    public function testErrorIsShownUnderQuiet(): void
    {
        $application = new Application($this->kernels[0]);
        $application->setAutoExit(false);
        $output = new BufferedConsoleOutput();

        $code = $output->runCommandLine($application, ['change-guard:snapshot', '--quiet', $this->directory.'/missing/baseline.json']);

        self::assertSame(SnapshotCommand::EXIT_ERROR, $code);
        self::assertSame('', $output->fetch());
        self::assertSame(\sprintf("Error: the snapshot file \"%s/missing/baseline.json\" cannot be written: its directory does not exist.\n", $this->directory), $output->fetchErrors());
    }

    public function testWritesTheEncoderBytesOfTheKernelRoutes(): void
    {
        $path = $this->directory.'/baseline.json';

        $tester = $this->execute($path);

        self::assertSame(SnapshotCommand::EXIT_OK, $tester->getStatusCode());
        self::assertSame(\sprintf("Route snapshot written to \"%s\": 3 routes, 1 alias.\n", $path), $tester->getDisplay());
        self::assertSame('', $tester->getErrorOutput());

        $container = $this->kernels[0]->getContainer();
        $collector = $container->get('test.change_guard.route_snapshot_collector');
        $encoder = $container->get('test.change_guard.route_snapshot_json_encoder');
        $decoder = $container->get('test.change_guard.route_snapshot_json_decoder');
        self::assertInstanceOf(RouteSnapshotCollector::class, $collector);
        self::assertInstanceOf(RouteSnapshotJsonEncoder::class, $encoder);
        self::assertInstanceOf(RouteSnapshotJsonDecoder::class, $decoder);
        $written = file_get_contents($path);
        self::assertIsString($written);
        self::assertSame($encoder->encode($collector->collect()), $written);
        self::assertSame($written, $encoder->encode($decoder->decode($written)));
        self::assertSame(['baseline.json'], $this->listing());
    }

    public function testReplacesAnExistingFile(): void
    {
        $path = $this->directory.'/baseline.json';
        file_put_contents($path, 'previous');

        self::assertSame(SnapshotCommand::EXIT_OK, $this->execute($path)->getStatusCode());
        self::assertStringStartsWith('{', (string) file_get_contents($path));
        self::assertSame(['baseline.json'], $this->listing());
    }

    public function testMissingDirectoryExitsTwoWithoutWritingAnything(): void
    {
        $path = $this->directory.'/missing/baseline.json';

        $this->assertFailure($path, \sprintf('the snapshot file "%s" cannot be written: its directory does not exist.', $path));
        self::assertSame([], $this->listing());
    }

    public function testDirectoryTargetExitsTwoAndStaysADirectory(): void
    {
        mkdir($this->directory.'/baseline.json');

        $this->assertFailure($this->directory.'/baseline.json', \sprintf('the snapshot file "%s/baseline.json" cannot be written: it is a directory.', $this->directory));
        self::assertSame(['baseline.json'], $this->listing());
        self::assertDirectoryExists($this->directory.'/baseline.json');
    }

    public function testRegularFileAsDirectoryExitsTwoAndKeepsTheFile(): void
    {
        file_put_contents($this->directory.'/file', 'kept');

        $this->assertFailure($this->directory.'/file/baseline.json', \sprintf('the snapshot file "%s/file/baseline.json" cannot be written: its parent is not a directory.', $this->directory));
        self::assertSame('kept', file_get_contents($this->directory.'/file'));
        self::assertSame(['file'], $this->listing());
    }

    public function testStreamWrapperPathExitsTwo(): void
    {
        $this->assertFailure('php://stdout', 'the snapshot file "php://stdout" cannot be written: only local file paths are supported.');
    }

    public function testPathIsPrintedEscaped(): void
    {
        $path = $this->directory."/<error>\nbase.json";

        $tester = $this->execute($path);

        self::assertSame(SnapshotCommand::EXIT_OK, $tester->getStatusCode());
        self::assertSame(\sprintf("Route snapshot written to \"%s/<error>\\u000abase.json\": 3 routes, 1 alias.\n", $this->directory), $tester->getDisplay());
    }

    private function assertFailure(string $path, string $error): void
    {
        $tester = $this->execute($path);

        self::assertSame(SnapshotCommand::EXIT_ERROR, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame('Error: '.$error."\n", $tester->getErrorOutput());
    }

    private function execute(string $path): CommandTester
    {
        $tester = new CommandTester((new Application($this->kernels[0]))->find('change-guard:snapshot'));
        $tester->execute(['file' => $path], ['capture_stderr_separately' => true, 'decorated' => false]);

        return $tester;
    }

    /**
     * @return list<string>
     */
    private function listing(): array
    {
        $entries = scandir($this->directory);
        self::assertIsArray($entries);

        return array_values(array_diff($entries, ['.', '..']));
    }
}
