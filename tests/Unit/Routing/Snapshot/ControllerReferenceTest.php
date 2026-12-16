<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Routing\Snapshot;

use ChangeGuard\Routing\Snapshot\ControllerReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ControllerReference::class)]
final class ControllerReferenceTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function knownControllers(): iterable
    {
        yield 'class and method with leading backslash' => ['\App\Ctrl::run', 'App\Ctrl::run'];
        yield 'invokable class' => ['App\Ctrl', 'App\Ctrl'];
        yield 'service id and method' => ['app.service::run', 'app.service::run'];
        yield 'invokable service id' => ['app.service', 'app.service'];
        yield 'array of class and method' => [['App\Ctrl', 'run'], 'App\Ctrl::run'];
        yield 'array with leading backslash' => [['\App\Ctrl', 'run'], 'App\Ctrl::run'];
        yield 'non-ASCII class name' => ['App\Contrôleur::exécuter', 'App\Contrôleur::exécuter'];
    }

    #[DataProvider('knownControllers')]
    public function testSafeIdentifiersAreKnown(mixed $value, string $identifier): void
    {
        $controller = ControllerReference::fromRouteValue($value);

        self::assertSame(ControllerReference::KNOWN, $controller->status());
        self::assertSame($identifier, $controller->identifier());
        self::assertNull($controller->kind());
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function unsupportedControllers(): iterable
    {
        yield 'closure' => [static fn (): string => 'secret', ControllerReference::KIND_CLOSURE];
        yield 'object' => [new \stdClass(), ControllerReference::KIND_OBJECT];
        yield 'invokable object' => [new class {
            public function __invoke(): void
            {
            }
        }, ControllerReference::KIND_OBJECT];
        yield 'integer' => [42, ControllerReference::KIND_SCALAR];
        yield 'boolean' => [true, ControllerReference::KIND_SCALAR];
        yield 'float' => [1.5, ControllerReference::KIND_SCALAR];
        yield 'array with object' => [[new \stdClass(), 'run'], ControllerReference::KIND_ARRAY];
        yield 'array with three elements' => [['App\Ctrl', 'run', 'x'], ControllerReference::KIND_ARRAY];
        yield 'array with string keys' => [['class' => 'App\Ctrl', 'method' => 'run'], ControllerReference::KIND_ARRAY];
        yield 'array with malformed method' => [['App\Ctrl', 'run secret'], ControllerReference::KIND_ARRAY];
        yield 'string with spaces' => ['App\Ctrl::run password=secret', ControllerReference::KIND_STRING];
        yield 'string with two leading backslashes' => ['\\\App\Ctrl', ControllerReference::KIND_STRING];
        yield 'string with trailing newline' => ["App\\Ctrl\n", ControllerReference::KIND_STRING];
        yield 'string with two method separators' => ['App\Ctrl::run::again', ControllerReference::KIND_STRING];
        yield 'single colon' => ['app.service:run', ControllerReference::KIND_STRING];
        yield 'empty string' => ['', ControllerReference::KIND_STRING];
        yield 'invalid UTF-8' => ["App\\Ctrl\xff\xfe", ControllerReference::KIND_STRING];
    }

    #[DataProvider('unsupportedControllers')]
    public function testOtherValuesAreUnsupportedWithTheirKindOnly(mixed $value, string $kind): void
    {
        $controller = ControllerReference::fromRouteValue($value);

        self::assertSame(ControllerReference::UNSUPPORTED, $controller->status());
        self::assertSame($kind, $controller->kind());
        self::assertNull($controller->identifier());
    }

    public function testMissingValueIsAbsent(): void
    {
        $controller = ControllerReference::fromRouteValue(null);

        self::assertSame(ControllerReference::ABSENT, $controller->status());
        self::assertNull($controller->identifier());
        self::assertNull($controller->kind());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidKnownIdentifiers(): iterable
    {
        yield 'leading backslash' => ['\App\Ctrl'];
        yield 'spaces' => ['App\Ctrl::run password=secret'];
        yield 'empty' => [''];
        yield 'invalid UTF-8' => ["App\\Ctrl\xff"];
        yield 'single colon' => ['app.service:run'];
    }

    #[DataProvider('invalidKnownIdentifiers')]
    public function testKnownRejectsAnIdentifierThatIsNotNormalizedAndSafe(string $identifier): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ControllerReference::known($identifier);
    }

    public function testKnownAcceptsANormalizedIdentifier(): void
    {
        self::assertSame('App\Ctrl::run', ControllerReference::known('App\Ctrl::run')->identifier());
    }

    public function testUnsupportedRejectsAnUnknownKind(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ControllerReference::unsupported('sk_live_secret');
    }

    public function testUnsupportedAcceptsEveryDeclaredKind(): void
    {
        foreach ([ControllerReference::KIND_CLOSURE, ControllerReference::KIND_OBJECT, ControllerReference::KIND_ARRAY, ControllerReference::KIND_SCALAR, ControllerReference::KIND_STRING] as $kind) {
            self::assertSame($kind, ControllerReference::unsupported($kind)->kind());
        }
    }
}
