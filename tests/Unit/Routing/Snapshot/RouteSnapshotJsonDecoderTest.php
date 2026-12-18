<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Routing\Snapshot;

use ChangeGuard\Routing\Snapshot\AliasEntry;
use ChangeGuard\Routing\Snapshot\ControllerReference;
use ChangeGuard\Routing\Snapshot\HttpMethods;
use ChangeGuard\Routing\Snapshot\InvalidRouteSnapshotException;
use ChangeGuard\Routing\Snapshot\JsonDuplicateMemberDetector;
use ChangeGuard\Routing\Snapshot\RouteEntry;
use ChangeGuard\Routing\Snapshot\RouteSnapshot;
use ChangeGuard\Routing\Snapshot\RouteSnapshotFactory;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonDecoder;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonEncoder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(RouteSnapshotJsonDecoder::class)]
#[CoversClass(InvalidRouteSnapshotException::class)]
#[UsesClass(JsonDuplicateMemberDetector::class)]
#[UsesClass(RouteSnapshotJsonEncoder::class)]
#[UsesClass(RouteSnapshotFactory::class)]
#[UsesClass(RouteSnapshot::class)]
#[UsesClass(RouteEntry::class)]
#[UsesClass(AliasEntry::class)]
#[UsesClass(HttpMethods::class)]
#[UsesClass(ControllerReference::class)]
final class RouteSnapshotJsonDecoderTest extends TestCase
{
    public function testEncoderOutputRoundTripsByteForByte(): void
    {
        $json = self::encode(self::fixtureCollection());

        $snapshot = (new RouteSnapshotJsonDecoder())->decode($json);

        self::assertSame($json, (new RouteSnapshotJsonEncoder())->encode($snapshot));
        self::assertEquals((new RouteSnapshotFactory())->fromRouteCollection(self::fixtureCollection()), $snapshot);
    }

    public function testEmptyNumericAndNonAsciiSnapshotsRoundTrip(): void
    {
        $collection = new RouteCollection();
        $collection->add('10', new Route('/ten'));
        $collection->add('0', new Route('/zéro'), 5);
        $collection->add('café_ß', new Route('/café/日本'));
        $collection->addAlias('1', '0');

        foreach ([new RouteCollection(), $collection] as $source) {
            $json = self::encode($source);
            $snapshot = (new RouteSnapshotJsonDecoder())->decode($json);

            self::assertSame($json, (new RouteSnapshotJsonEncoder())->encode($snapshot));
        }

        $snapshot = (new RouteSnapshotJsonDecoder())->decode(self::encode($collection));
        self::assertSame(['0', '10', 'café_ß'], $snapshot->precedence);
        self::assertSame('/zéro', $snapshot->routes['0']->path);
        self::assertTrue($snapshot->aliases['1']->targetRegistered);
    }

    public function testInvalidJsonKeepsTheJsonExceptionAsPrevious(): void
    {
        try {
            (new RouteSnapshotJsonDecoder())->decode('{"format": ');
            self::fail('Invalid JSON must be refused.');
        } catch (InvalidRouteSnapshotException $exception) {
            self::assertSame('$', $exception->location());
            self::assertSame('not valid JSON', $exception->reason());
            self::assertInstanceOf(\JsonException::class, $exception->getPrevious());
        }
    }

    /**
     * @param \Closure(\stdClass): mixed $mutate returns the document to encode
     */
    #[DataProvider('malformedSnapshots')]
    public function testRejectsMalformedSnapshots(\Closure $mutate, string $location): void
    {
        $document = json_decode(self::encode(self::fixtureCollection()), false, flags: \JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $document);
        $json = json_encode($mutate($document), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);

        try {
            (new RouteSnapshotJsonDecoder())->decode($json);
            self::fail('The malformed snapshot must be refused.');
        } catch (InvalidRouteSnapshotException $exception) {
            self::assertSame($location, $exception->location());
            self::assertStringContainsString(' at '.$location.': ', $exception->getMessage());
            self::assertStringNotContainsString('SECRET', $exception->getMessage());
        }
    }

    /**
     * @return iterable<string, array{\Closure(\stdClass): mixed, string}>
     */
    public static function malformedSnapshots(): iterable
    {
        // Top level.
        yield 'top level list' => [static fn (\stdClass $d): array => [$d], '$'];
        yield 'top level scalar' => [static fn (\stdClass $d): string => 'SECRET', '$'];
        yield 'other format' => [static fn (\stdClass $d): \stdClass => self::set($d, 'format', 'SECRET.routes'), 'format'];
        yield 'version 2' => [static fn (\stdClass $d): \stdClass => self::set($d, 'version', 2), 'version'];
        yield 'version as string' => [static fn (\stdClass $d): \stdClass => self::set($d, 'version', '1'), 'version'];
        yield 'version as float' => [static fn (\stdClass $d): \stdClass => self::set($d, 'version', 1.5), 'version'];
        yield 'version 2 with an extra top-level key' => [static fn (\stdClass $d): \stdClass => self::set(self::set($d, 'version', 2), 'extra', 'SECRET'), 'version'];
        yield 'version 2 missing a top-level key' => [static fn (\stdClass $d): \stdClass => self::unset(self::set($d, 'version', 2), 'routes'), 'version'];
        yield 'other format only' => [static fn (\stdClass $d): \stdClass => (object) ['format' => 'other'], 'format'];
        yield 'version without format' => [static fn (\stdClass $d): \stdClass => (object) ['version' => 1], 'format'];
        yield 'missing top-level key' => [static fn (\stdClass $d): \stdClass => self::unset($d, 'precedence'), 'precedence'];
        yield 'unknown top-level key' => [static fn (\stdClass $d): \stdClass => self::set($d, 'extra', 'SECRET'), '"extra"'];
        yield 'not_captured changed' => [static fn (\stdClass $d): \stdClass => self::set($d, 'not_captured', ['host']), 'not_captured'];
        yield 'routes as list' => [static fn (\stdClass $d): \stdClass => self::set($d, 'routes', []), 'routes'];
        yield 'aliases as list' => [static fn (\stdClass $d): \stdClass => self::set($d, 'aliases', []), 'aliases'];
        yield 'precedence as object' => [static fn (\stdClass $d): \stdClass => self::set($d, 'precedence', new \stdClass()), 'precedence'];
        yield 'precedence with non-string' => [static fn (\stdClass $d): \stdClass => self::set($d, 'precedence', ['show', 1]), 'precedence.1'];

        yield 'unknown top-level key with a quote and a newline' => [static fn (\stdClass $d): \stdClass => self::set($d, "a\"b\nc", 'SECRET'), '"a\\"b\\nc"'];

        // Route.
        yield 'route as list' => [static fn (\stdClass $d): \stdClass => self::setRoute($d, 'show', null, []), 'routes."show"'];
        yield 'missing route key' => [static fn (\stdClass $d): \stdClass => self::unsetIn($d, ['routes', 'show'], 'path'), 'routes."show".path'];
        yield 'unknown route key' => [static fn (\stdClass $d): \stdClass => self::setRoute($d, 'show', 'host', 'SECRET'), 'routes."show"."host"'];
        yield 'path not a string' => [static fn (\stdClass $d): \stdClass => self::setRoute($d, 'show', 'path', 1), 'routes."show".path'];

        // Methods.
        yield 'methods as list' => [static fn (\stdClass $d): \stdClass => self::setRoute($d, 'show', 'methods', ['GET']), 'routes."show".methods'];
        yield 'missing restricted' => [static fn (\stdClass $d): \stdClass => self::unsetIn($d, ['routes', 'show', 'methods'], 'restricted'), 'routes."show".methods.restricted'];
        yield 'restricted not boolean' => [static fn (\stdClass $d): \stdClass => self::setMethods($d, 'show', ['restricted' => 1, 'allowed' => ['GET']]), 'routes."show".methods.restricted'];
        yield 'missing allowed' => [static fn (\stdClass $d): \stdClass => self::setMethods($d, 'show', ['restricted' => true]), 'routes."show".methods.allowed'];
        yield 'allowed when unrestricted' => [static fn (\stdClass $d): \stdClass => self::setMethods($d, 'show', ['restricted' => false, 'allowed' => ['GET']]), 'routes."show".methods."allowed"'];
        yield 'unknown methods key' => [static fn (\stdClass $d): \stdClass => self::setMethods($d, 'show', ['restricted' => true, 'allowed' => ['GET'], 'any' => true]), 'routes."show".methods."any"'];
        yield 'allowed empty' => [static fn (\stdClass $d): \stdClass => self::setMethods($d, 'show', ['restricted' => true, 'allowed' => []]), 'routes."show".methods.allowed'];
        yield 'allowed lower-case' => [static fn (\stdClass $d): \stdClass => self::setMethods($d, 'show', ['restricted' => true, 'allowed' => ['get']]), 'routes."show".methods.allowed'];
        yield 'allowed unsorted' => [static fn (\stdClass $d): \stdClass => self::setMethods($d, 'show', ['restricted' => true, 'allowed' => ['POST', 'GET']]), 'routes."show".methods.allowed'];
        yield 'allowed duplicated' => [static fn (\stdClass $d): \stdClass => self::setMethods($d, 'show', ['restricted' => true, 'allowed' => ['GET', 'GET']]), 'routes."show".methods.allowed'];
        yield 'allowed non-string' => [static fn (\stdClass $d): \stdClass => self::setMethods($d, 'show', ['restricted' => true, 'allowed' => ['GET', 1]]), 'routes."show".methods.allowed.1'];
        yield 'allowed as object' => [static fn (\stdClass $d): \stdClass => self::setMethods($d, 'show', ['restricted' => true, 'allowed' => (object) ['GET' => 'GET']]), 'routes."show".methods.allowed'];

        // Controller.
        yield 'controller as string' => [static fn (\stdClass $d): \stdClass => self::setRoute($d, 'show', 'controller', 'App\Ctrl'), 'routes."show".controller'];
        yield 'unknown controller status' => [static fn (\stdClass $d): \stdClass => self::setController($d, 'show', ['status' => 'SECRET']), 'routes."show".controller.status'];
        // A loose comparison would take `true` for "known".
        foreach (['true' => true, 'false' => false, '0' => 0, '1' => 1, 'null' => null, 'array' => ['known'], 'object' => (object) ['known' => 'known'], 'upper-case string' => 'KNOWN'] as $label => $status) {
            yield 'controller status '.$label => [static fn (\stdClass $d): \stdClass => self::setController($d, 'show', ['status' => $status, 'identifier' => 'App\Ctrl']), 'routes."show".controller.status'];
        }
        yield 'missing controller status' => [static fn (\stdClass $d): \stdClass => self::setController($d, 'show', ['identifier' => 'App\Ctrl']), 'routes."show".controller.status'];
        yield 'known without identifier' => [static fn (\stdClass $d): \stdClass => self::setController($d, 'show', ['status' => 'known']), 'routes."show".controller.identifier'];
        yield 'known with unsafe identifier' => [static fn (\stdClass $d): \stdClass => self::setController($d, 'show', ['status' => 'known', 'identifier' => 'App\Ctrl::run SECRET']), 'routes."show".controller.identifier'];
        yield 'known with leading backslash' => [static fn (\stdClass $d): \stdClass => self::setController($d, 'show', ['status' => 'known', 'identifier' => '\App\Ctrl']), 'routes."show".controller.identifier'];
        yield 'known identifier not a string' => [static fn (\stdClass $d): \stdClass => self::setController($d, 'show', ['status' => 'known', 'identifier' => 1]), 'routes."show".controller.identifier'];
        yield 'known with kind' => [static fn (\stdClass $d): \stdClass => self::setController($d, 'show', ['status' => 'known', 'identifier' => 'App\Ctrl', 'kind' => 'closure']), 'routes."show".controller."kind"'];
        yield 'absent with identifier' => [static fn (\stdClass $d): \stdClass => self::setController($d, 'show', ['status' => 'absent', 'identifier' => 'App\Ctrl']), 'routes."show".controller."identifier"'];
        yield 'unknown unsupported kind' => [static fn (\stdClass $d): \stdClass => self::setController($d, 'show', ['status' => 'unsupported', 'kind' => 'SECRET']), 'routes."show".controller.kind'];
        yield 'unsupported without kind' => [static fn (\stdClass $d): \stdClass => self::setController($d, 'show', ['status' => 'unsupported']), 'routes."show".controller.kind'];

        // Alias.
        yield 'alias as list' => [static fn (\stdClass $d): \stdClass => self::setIn($d, ['aliases'], 'view', []), 'aliases."view"'];
        yield 'missing alias key' => [static fn (\stdClass $d): \stdClass => self::unsetIn($d, ['aliases', 'view'], 'target_registered'), 'aliases."view".target_registered'];
        yield 'unknown alias key' => [static fn (\stdClass $d): \stdClass => self::setIn($d, ['aliases', 'view'], 'deprecated', true), 'aliases."view"."deprecated"'];
        yield 'alias target not a string' => [static fn (\stdClass $d): \stdClass => self::setIn($d, ['aliases', 'view'], 'target', 1), 'aliases."view".target'];
        yield 'target_registered not boolean' => [static fn (\stdClass $d): \stdClass => self::setIn($d, ['aliases', 'view'], 'target_registered', 'true'), 'aliases."view".target_registered'];

        // Consistency.
        yield 'name both route and alias' => [static fn (\stdClass $d): \stdClass => self::setIn($d, ['aliases'], 'home', (object) ['target' => 'show', 'target_registered' => true]), 'aliases."home"'];
        yield 'target_registered wrongly true' => [static fn (\stdClass $d): \stdClass => self::setIn($d, ['aliases', 'view'], 'target', 'missing'), 'aliases."view".target_registered'];
        yield 'target_registered wrongly false' => [static fn (\stdClass $d): \stdClass => self::setIn($d, ['aliases', 'ghost'], 'target', 'show'), 'aliases."ghost".target_registered'];
        yield 'precedence missing a route' => [static fn (\stdClass $d): \stdClass => self::set($d, 'precedence', ['show', 'home']), 'precedence'];
        yield 'precedence duplicating a route' => [static fn (\stdClass $d): \stdClass => self::set($d, 'precedence', ['show', 'home', 'callback', 'show']), 'precedence'];
        yield 'precedence adding a name' => [static fn (\stdClass $d): \stdClass => self::set($d, 'precedence', ['show', 'home', 'callback', 'view']), 'precedence'];
    }

    #[DataProvider('duplicateMembers')]
    public function testRejectsDuplicateMembers(string $search, string $replace, string $location): void
    {
        $json = self::encode(self::fixtureCollection());
        self::assertSame(1, substr_count($json, $search));
        $json = str_replace($search, $replace, $json);
        // json_decode() alone accepts the document and keeps the last duplicate.
        self::assertInstanceOf(\stdClass::class, json_decode($json, false, flags: \JSON_THROW_ON_ERROR));

        try {
            (new RouteSnapshotJsonDecoder())->decode($json);
            self::fail('A duplicate member must be refused.');
        } catch (InvalidRouteSnapshotException $exception) {
            self::assertSame($location, $exception->location());
            self::assertSame(\sprintf('Invalid route snapshot at %s: is a duplicate member.', $location), $exception->getMessage());
            self::assertStringNotContainsString('SECRET', $exception->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function duplicateMembers(): iterable
    {
        $home = '{"path": "/SECRET", "methods": {"restricted": false}, "controller": {"status": "absent"}}';
        $view = '{"target": "show", "target_registered": true}';

        yield 'top-level key' => ['"version": 1,', '"version": 1, "version": 1,', 'version'];
        yield 'top-level key escaped' => ['"version": 1,', '"version": 1, "\\u0076ersion": 1,', 'version'];
        yield 'unknown top-level key' => ['"version": 1,', '"version": 1, "a\\"b": "SECRET", "a\\u0022b": "SECRET",', '"a\\"b"'];
        yield 'route name' => ['"routes": {', '"routes": {"home": '.$home.',', 'routes."home"'];
        yield 'route name escaped' => ['"routes": {', '"routes": {"\\u0073how": '.$home.',', 'routes."show"'];
        yield 'route key' => ['"path": "/callback",', '"path": "/callback", "path": "/SECRET",', 'routes."callback".path'];
        yield 'methods key' => ['"restricted": true,', '"restricted": true, "restricted": true,', 'routes."show".methods.restricted'];
        yield 'controller key' => ['"identifier": "App\\\\Home"', '"identifier": "App\\\\Home", "identifier": "SECRET"', 'routes."home".controller.identifier'];
        yield 'controller status' => ['"status": "unsupported",', '"status": "known", "status": "unsupported",', 'routes."callback".controller.status'];
        yield 'alias name' => ['"aliases": {', '"aliases": {"view": '.$view.',', 'aliases."view"'];
        yield 'alias key' => ['"target": "missing",', '"target": "missing", "target": "SECRET",', 'aliases."ghost".target'];
        yield 'key of an object in an array' => ['"precedence": [', '"precedence": [{"a": 1, "\\u0061": 2},', 'precedence.0."a"'];
        yield 'first duplicate in document order' => ['"path": "/callback",', '"path": "/callback", "path": "/SECRET", "methods": {}, "methods": {},', 'routes."callback".path'];
        yield 'inner duplicate before the outer one' => ['"version": 1,', '"version": 1, "x": {"y": 1, "y": 2}, "x": 1,', '"x"."y"'];
    }

    public function testNamesEqualToOtherStringsAreNotDuplicates(): void
    {
        $collection = new RouteCollection();
        // Names and paths holding quotes, braces, colons and commas, and values equal to keys of the same object.
        $collection->add('path', new Route('/path', ['_controller' => 'App\Ctrl']));
        $collection->add('a":{"path":"b",', new Route('/a\\":{,}[]"', methods: ['GET']));
        $collection->add('show', new Route('/show'));
        $collection->add('target', new Route('/target'));
        $collection->addAlias('to_target', 'target');
        $collection->addAlias('"show"', 'show');
        $json = self::encode($collection);

        $snapshot = (new RouteSnapshotJsonDecoder())->decode($json);

        self::assertSame($json, (new RouteSnapshotJsonEncoder())->encode($snapshot));
        self::assertSame('/path', $snapshot->routes['path']->path);
        self::assertSame('/a\\":{,}[]"', $snapshot->routes['a":{"path":"b",']->path);
        self::assertSame('target', $snapshot->aliases['to_target']->target);
        self::assertSame('show', $snapshot->aliases['"show"']->target);
    }

    public function testNamesAreQuotedInLocations(): void
    {
        $name = "a\"b\nc";
        $collection = new RouteCollection();
        $collection->add($name, new Route('/'));
        $collection->addAlias("x\"\ty", $name);
        $json = self::encode($collection);
        $document = static function () use ($json): \stdClass {
            $document = json_decode($json, false, flags: \JSON_THROW_ON_ERROR);
            self::assertInstanceOf(\stdClass::class, $document);

            return $document;
        };

        $cases = [
            'routes."a\\"b\\nc".path' => self::setRoute($document(), $name, 'path', 1),
            'aliases."x\\"\\ty".target' => self::setIn($document(), ['aliases', "x\"\ty"], 'target', 1),
        ];
        foreach ($cases as $location => $mutated) {
            try {
                (new RouteSnapshotJsonDecoder())->decode(json_encode($mutated, \JSON_THROW_ON_ERROR));
                self::fail('The malformed snapshot must be refused.');
            } catch (InvalidRouteSnapshotException $exception) {
                self::assertSame($location, $exception->location());
                self::assertSame(\sprintf('Invalid route snapshot at %s: must be a string.', $location), $exception->getMessage());
                self::assertStringNotContainsString("\n", $exception->getMessage());
            }
        }
    }

    private static function fixtureCollection(): RouteCollection
    {
        $collection = new RouteCollection();
        $collection->add('show', new Route('/products/{id}', ['_controller' => 'App\Ctrl::show'], methods: ['GET', 'head']));
        $collection->add('home', new Route('/', ['_controller' => 'App\Home']));
        $collection->add('callback', new Route('/callback', ['_controller' => static fn (): string => 'x']));
        $collection->addAlias('view', 'show');
        $collection->addAlias('ghost', 'missing');

        return $collection;
    }

    private static function encode(RouteCollection $collection): string
    {
        return (new RouteSnapshotJsonEncoder())->encode((new RouteSnapshotFactory())->fromRouteCollection($collection));
    }

    private static function set(\stdClass $document, string $key, mixed $value): \stdClass
    {
        $document->{$key} = $value;

        return $document;
    }

    private static function unset(\stdClass $document, string $key): \stdClass
    {
        unset($document->{$key});

        return $document;
    }

    /**
     * @param list<string> $path
     */
    private static function setIn(\stdClass $document, array $path, string $key, mixed $value): \stdClass
    {
        self::at($document, $path)->{$key} = $value;

        return $document;
    }

    /**
     * @param list<string> $path
     */
    private static function unsetIn(\stdClass $document, array $path, string $key): \stdClass
    {
        unset(self::at($document, $path)->{$key});

        return $document;
    }

    private static function setRoute(\stdClass $document, string $name, ?string $key, mixed $value): \stdClass
    {
        return null === $key ? self::setIn($document, ['routes'], $name, $value) : self::setIn($document, ['routes', $name], $key, $value);
    }

    /**
     * @param array<string, mixed> $methods
     */
    private static function setMethods(\stdClass $document, string $name, array $methods): \stdClass
    {
        return self::setRoute($document, $name, 'methods', (object) $methods);
    }

    /**
     * @param array<string, mixed> $controller
     */
    private static function setController(\stdClass $document, string $name, array $controller): \stdClass
    {
        return self::setRoute($document, $name, 'controller', (object) $controller);
    }

    /**
     * @param list<string> $path
     */
    private static function at(\stdClass $document, array $path): \stdClass
    {
        foreach ($path as $key) {
            $document = $document->{$key};
            self::assertInstanceOf(\stdClass::class, $document);
        }

        return $document;
    }
}
