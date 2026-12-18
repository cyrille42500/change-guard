<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Command;

use ChangeGuard\Command\SnapshotCommand;
use ChangeGuard\Console\ConsoleText;
use ChangeGuard\File\AtomicFileWriter;
use ChangeGuard\File\BaselineFileReader;
use ChangeGuard\File\FileOperationException;
use ChangeGuard\File\LocalPath;
use ChangeGuard\Routing\Snapshot\AliasEntry;
use ChangeGuard\Routing\Snapshot\ControllerReference;
use ChangeGuard\Routing\Snapshot\HttpMethods;
use ChangeGuard\Routing\Snapshot\RouteEntry;
use ChangeGuard\Routing\Snapshot\RouteSnapshot;
use ChangeGuard\Routing\Snapshot\RouteSnapshotCollector;
use ChangeGuard\Routing\Snapshot\RouteSnapshotFactory;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonEncoder;
use ChangeGuard\Tests\Fixtures\StubRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Exception\RuntimeException as ConsoleRuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\Output;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

#[CoversClass(SnapshotCommand::class)]
#[UsesClass(ConsoleText::class)]
#[UsesClass(AtomicFileWriter::class)]
#[UsesClass(FileOperationException::class)]
#[UsesClass(LocalPath::class)]
#[UsesClass(RouteSnapshotCollector::class)]
#[UsesClass(RouteSnapshotFactory::class)]
#[UsesClass(RouteSnapshotJsonEncoder::class)]
#[UsesClass(RouteSnapshot::class)]
#[UsesClass(RouteEntry::class)]
#[UsesClass(AliasEntry::class)]
#[UsesClass(HttpMethods::class)]
#[UsesClass(ControllerReference::class)]
final class SnapshotCommandTest extends TestCase
{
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

    public function testWritesTheSnapshotAndCountsRoutesAndAliases(): void
    {
        $routes = new RouteCollection();
        $routes->add('a', new Route('/a'));
        $routes->add('b', new Route('/b'));
        $routes->addAlias('c', 'a');
        $routes->addAlias('d', 'b');

        $tester = $this->execute(new StubRouter($routes));

        self::assertSame(SnapshotCommand::EXIT_OK, $tester->getStatusCode());
        self::assertSame(\sprintf("Route snapshot written to \"%s/baseline.json\": 2 routes, 2 aliases.\n", $this->directory), $tester->getDisplay());
        self::assertSame((new RouteSnapshotJsonEncoder())->encode((new RouteSnapshotFactory())->fromRouteCollection($routes)), file_get_contents($this->directory.'/baseline.json'));
    }

    public function testUnencodableRoutesExitTwoWithoutEchoingThePathOrWritingAFile(): void
    {
        $routes = new RouteCollection();
        $routes->add('invalid', new Route("/ROUTE-SECRET-\xFF"));

        $tester = $this->execute(new StubRouter($routes));

        self::assertSame(SnapshotCommand::EXIT_ERROR, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame("Error: the current routes cannot be encoded: a route or alias name, path, alias target or controller identifier is not valid UTF-8.\n", $tester->getErrorOutput());
        self::assertSame([], $this->listing());
    }

    public function testCollectionFailureExitsTwoWithTheEscapedReason(): void
    {
        $router = new StubRouter(new \RuntimeException("Routes cannot be loaded <error>x</error>\n\e[31m"));

        $tester = $this->execute($router);

        self::assertSame(SnapshotCommand::EXIT_ERROR, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame("Error: the current routes cannot be collected: Routes cannot be loaded <error>x</error>\\u000a\\u001b[31m\n", $tester->getErrorOutput());
        self::assertSame([], $this->listing());
    }

    public function testFailedReplaceKeepsTheExistingFile(): void
    {
        file_put_contents($this->directory.'/baseline.json', 'previous');
        $writer = new AtomicFileWriter(static fn (): bool => false);

        $tester = $this->execute(new StubRouter(new RouteCollection()), $writer);

        self::assertSame(SnapshotCommand::EXIT_ERROR, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame(\sprintf("Error: the snapshot file \"%s/baseline.json\" cannot be written: it cannot be replaced.\n", $this->directory), $tester->getErrorOutput());
        self::assertSame('previous', file_get_contents($this->directory.'/baseline.json'));
        self::assertSame(['baseline.json'], $this->listing());
    }

    public function testWritesASnapshotOfExactlyTheLimit(): void
    {
        $routes = new RouteCollection();
        $routes->add('a', new Route('/a'));
        $json = (new RouteSnapshotJsonEncoder())->encode((new RouteSnapshotFactory())->fromRouteCollection($routes));

        $tester = $this->execute(new StubRouter($routes), maxBytes: \strlen($json));

        self::assertSame(SnapshotCommand::EXIT_OK, $tester->getStatusCode());
        self::assertSame($json, file_get_contents($this->directory.'/baseline.json'));
    }

    public function testRefusesASnapshotOverTheLimitAndKeepsTheExistingFile(): void
    {
        $routes = new RouteCollection();
        $routes->add('a', new Route('/a'));
        $length = \strlen((new RouteSnapshotJsonEncoder())->encode((new RouteSnapshotFactory())->fromRouteCollection($routes)));
        file_put_contents($this->directory.'/baseline.json', 'previous');

        $tester = $this->execute(new StubRouter($routes), maxBytes: $length - 1);

        self::assertSame(SnapshotCommand::EXIT_ERROR, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame(\sprintf("Error: the snapshot file \"%s/baseline.json\" cannot be written: the snapshot takes %d bytes, more than the %d-byte limit of a baseline.\n", $this->directory, $length, $length - 1), $tester->getErrorOutput());
        self::assertSame('previous', file_get_contents($this->directory.'/baseline.json'));
        self::assertSame(['baseline.json'], $this->listing());
    }

    public function testErrorsAreShownUnderQuiet(): void
    {
        $tester = new CommandTester(new SnapshotCommand(new RouteSnapshotCollector(new StubRouter(new \RuntimeException('down')), new RouteSnapshotFactory()), new RouteSnapshotJsonEncoder(), new AtomicFileWriter()));

        $tester->execute(['file' => $this->directory.'/baseline.json'], ['capture_stderr_separately' => true, 'verbosity' => OutputInterface::VERBOSITY_QUIET]);

        self::assertSame(SnapshotCommand::EXIT_ERROR, $tester->getStatusCode());
        self::assertSame("Error: the current routes cannot be collected: down\n", $tester->getErrorOutput());
    }

    public function testConsoleExceptionFromExecutionIsNotTakenForAnInputError(): void
    {
        $command = new SnapshotCommand(new RouteSnapshotCollector(new StubRouter(new RouteCollection()), new RouteSnapshotFactory()), new RouteSnapshotJsonEncoder(), new AtomicFileWriter());
        $failingOutput = new class extends Output {
            protected function doWrite(string $message, bool $newline): void
            {
                throw new ConsoleRuntimeException('The output cannot be written.');
            }
        };

        try {
            $command->run(new ArrayInput(['file' => $this->directory.'/baseline.json']), $failingOutput);
            self::fail('The console exception raised while executing was not rethrown.');
        } catch (ConsoleRuntimeException $exception) {
            self::assertSame('The output cannot be written.', $exception->getMessage());
        }

        $output = new BufferedOutput();
        self::assertSame(SnapshotCommand::EXIT_ERROR, $command->run(new ArrayInput([]), $output));
        self::assertSame("Error: Not enough arguments (missing: \"file\").\nUsage: change-guard:snapshot <file>\n", $output->fetch());
    }

    private function execute(RouterInterface $router, AtomicFileWriter $writer = new AtomicFileWriter(), int $maxBytes = BaselineFileReader::MAX_BYTES): CommandTester
    {
        $command = new SnapshotCommand(new RouteSnapshotCollector($router, new RouteSnapshotFactory()), new RouteSnapshotJsonEncoder(), $writer, $maxBytes);
        $tester = new CommandTester($command);
        $tester->execute(['file' => $this->directory.'/baseline.json'], ['capture_stderr_separately' => true]);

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
