<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Command;

use ChangeGuard\Command\SnapshotCommand;
use ChangeGuard\Console\ConsoleText;
use ChangeGuard\File\AtomicFileWriter;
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RequestContext;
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

        $tester = $this->execute(self::router($routes));

        self::assertSame(SnapshotCommand::EXIT_OK, $tester->getStatusCode());
        self::assertSame(\sprintf("Route snapshot written to \"%s/baseline.json\": 2 routes, 2 aliases.\n", $this->directory), $tester->getDisplay());
        self::assertSame((new RouteSnapshotJsonEncoder())->encode((new RouteSnapshotFactory())->fromRouteCollection($routes)), file_get_contents($this->directory.'/baseline.json'));
    }

    public function testUnencodableRoutesExitTwoWithoutEchoingThePathOrWritingAFile(): void
    {
        $routes = new RouteCollection();
        $routes->add('invalid', new Route("/ROUTE-SECRET-\xFF"));

        $tester = $this->execute(self::router($routes));

        self::assertSame(SnapshotCommand::EXIT_ERROR, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame("Error: the current routes cannot be encoded: a route or alias name, path, alias target or controller identifier is not valid UTF-8.\n", $tester->getErrorOutput());
        self::assertSame([], $this->listing());
    }

    public function testCollectionFailureExitsTwoWithTheEscapedReason(): void
    {
        $router = self::router(new \RuntimeException("Routes cannot be loaded <error>x</error>\n\e[31m"));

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

        $tester = $this->execute(self::router(new RouteCollection()), $writer);

        self::assertSame(SnapshotCommand::EXIT_ERROR, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame(\sprintf("Error: the snapshot file \"%s/baseline.json\" cannot be written: it cannot be replaced.\n", $this->directory), $tester->getErrorOutput());
        self::assertSame('previous', file_get_contents($this->directory.'/baseline.json'));
        self::assertSame(['baseline.json'], $this->listing());
    }

    private function execute(RouterInterface $router, AtomicFileWriter $writer = new AtomicFileWriter()): CommandTester
    {
        $command = new SnapshotCommand(new RouteSnapshotCollector($router, new RouteSnapshotFactory()), new RouteSnapshotJsonEncoder(), $writer);
        $tester = new CommandTester($command);
        $tester->execute(['file' => $this->directory.'/baseline.json'], ['capture_stderr_separately' => true]);

        return $tester;
    }

    /**
     * A router that only returns the given routes, or throws the given exception.
     */
    private static function router(RouteCollection|\Throwable $routes): RouterInterface
    {
        return new class($routes) implements RouterInterface {
            private RequestContext $context;

            public function __construct(private readonly RouteCollection|\Throwable $routes)
            {
                $this->context = new RequestContext();
            }

            public function getRouteCollection(): RouteCollection
            {
                if ($this->routes instanceof \Throwable) {
                    throw $this->routes;
                }

                return $this->routes;
            }

            public function setContext(RequestContext $context): void
            {
                $this->context = $context;
            }

            public function getContext(): RequestContext
            {
                return $this->context;
            }

            /**
             * @param array<string, mixed> $parameters
             */
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                throw new \LogicException('Not used.');
            }

            /**
             * @return array<string, mixed>
             */
            public function match(string $pathinfo): array
            {
                throw new ResourceNotFoundException();
            }
        };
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
