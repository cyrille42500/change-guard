<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Routing\Snapshot;

use ChangeGuard\Routing\Snapshot\AliasEntry;
use ChangeGuard\Routing\Snapshot\ControllerReference;
use ChangeGuard\Routing\Snapshot\HttpMethods;
use ChangeGuard\Routing\Snapshot\RouteEntry;
use ChangeGuard\Routing\Snapshot\RouteSnapshot;
use ChangeGuard\Routing\Snapshot\RouteSnapshotFactory;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonEncoder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(RouteSnapshotJsonEncoder::class)]
#[CoversClass(RouteSnapshotFactory::class)]
#[CoversClass(RouteSnapshot::class)]
#[CoversClass(RouteEntry::class)]
#[CoversClass(AliasEntry::class)]
#[CoversClass(HttpMethods::class)]
#[CoversClass(ControllerReference::class)]
final class RouteSnapshotJsonEncoderTest extends TestCase
{
    public function testEncodesTheDocumentedFormat(): void
    {
        $collection = new RouteCollection();
        $collection->add('product_show', new Route('/products/{id}', ['_controller' => '\App\Controller\ProductController::show'], methods: ['get']));
        $collection->add('home', new Route('/', ['_controller' => 'App\Controller\HomeController']));
        $collection->add('legacy', new Route('/legacy'));
        $collection->add('callback', new Route('/callback', ['_controller' => static fn (): string => 'x']));
        $collection->addAlias('product_view', 'product_show');

        $expected = <<<'JSON'
            {
                "format": "change-guard.routes",
                "version": 1,
                "not_captured": [
                    "condition",
                    "defaults",
                    "host",
                    "options",
                    "requirements",
                    "schemes"
                ],
                "routes": {
                    "callback": {
                        "path": "/callback",
                        "methods": {
                            "restricted": false
                        },
                        "controller": {
                            "status": "unsupported",
                            "kind": "closure"
                        }
                    },
                    "home": {
                        "path": "/",
                        "methods": {
                            "restricted": false
                        },
                        "controller": {
                            "status": "known",
                            "identifier": "App\\Controller\\HomeController"
                        }
                    },
                    "legacy": {
                        "path": "/legacy",
                        "methods": {
                            "restricted": false
                        },
                        "controller": {
                            "status": "absent"
                        }
                    },
                    "product_show": {
                        "path": "/products/{id}",
                        "methods": {
                            "restricted": true,
                            "allowed": [
                                "GET"
                            ]
                        },
                        "controller": {
                            "status": "known",
                            "identifier": "App\\Controller\\ProductController::show"
                        }
                    }
                },
                "aliases": {
                    "product_view": {
                        "target": "product_show",
                        "target_registered": true
                    }
                },
                "precedence": [
                    "product_show",
                    "home",
                    "legacy",
                    "callback"
                ]
            }

            JSON;

        self::assertSame($expected, $this->encode($collection));
    }

    public function testRegistrationOrderOnlyChangesPrecedence(): void
    {
        $forward = new RouteCollection();
        $forward->add('a', new Route('/a', ['_controller' => 'App\A'], methods: ['GET']));
        $forward->add('b', new Route('/b', ['_controller' => 'App\B::run'], methods: ['POST', 'put']));
        $forward->addAlias('x', 'a');
        $forward->addAlias('y', 'b');

        $reverse = new RouteCollection();
        $reverse->addAlias('y', 'b');
        $reverse->addAlias('x', 'a');
        $reverse->add('b', new Route('/b', ['_controller' => 'App\B::run'], methods: ['put', 'POST']));
        $reverse->add('a', new Route('/a', ['_controller' => 'App\A'], methods: ['GET']));

        $first = $this->encode($forward);
        $second = $this->encode($reverse);

        self::assertSame(['a', 'b'], $this->decode($first)['precedence']);
        self::assertSame(['b', 'a'], $this->decode($second)['precedence']);
        self::assertNotSame($first, $second);
        self::assertSame(self::withoutPrecedence($first), self::withoutPrecedence($second));
    }

    public function testNoSecretLookingValueIsExported(): void
    {
        $collection = new RouteCollection();
        $collection->add('secret', new Route(
            '/secret/{token}',
            ['_controller' => 'App\Ctrl::run', 'api_key' => 'DEFAULT-SECRET-1', 'token' => 'DEFAULT-SECRET-2'],
            ['token' => 'REQUIREMENT-SECRET'],
            ['option_key' => 'OPTION-SECRET'],
            'HOST-SECRET.example',
            ['https'],
            ['GET'],
            'request.headers.get("X") == "CONDITION-SECRET"',
        ));
        $collection->add('closure', new Route('/closure', ['_controller' => static fn (): string => 'CLOSURE-SECRET']));
        $collection->add('malformed', new Route('/malformed', ['_controller' => 'App\Ctrl::run MALFORMED-SECRET']));

        $json = $this->encode($collection);

        foreach (['SECRET', 'HOST', 'https', 'option_key', 'api_key'] as $needle) {
            self::assertStringNotContainsString($needle, $json);
        }
        self::assertStringContainsString('"/secret/{token}"', $json);
    }

    public function testEmptyCollectionKeepsMapsAsObjects(): void
    {
        $json = $this->encode(new RouteCollection());

        self::assertStringContainsString("\"routes\": {},\n", $json);
        self::assertStringContainsString("\"aliases\": {},\n", $json);
        self::assertStringContainsString("\"precedence\": []\n", $json);
        self::assertStringEndsWith("}\n", $json);
    }

    public function testNumericAndNonAsciiNamesAndPathsAreEncoded(): void
    {
        $collection = new RouteCollection();
        $collection->add('0', new Route('/zéro'));
        $collection->add('café_ß', new Route('/café/日本'));
        $collection->addAlias('1', '0');

        $json = $this->encode($collection);

        self::assertStringContainsString('"0": {', $json);
        self::assertStringContainsString('"café_ß": {', $json);
        self::assertStringContainsString('"/café/日本"', $json);
        self::assertStringContainsString('"1": {', $json);

        $decoded = $this->decode($json);
        self::assertIsArray($decoded['routes']);
        self::assertSame(['0', 'café_ß'], array_map(strval(...), array_keys($decoded['routes'])));
        self::assertSame(['0', 'café_ß'], $decoded['precedence']);
    }

    public function testInvalidUtf8NameOrPathFailsWithoutPartialOutput(): void
    {
        foreach (["bad\xff" => '/ok', 'ok' => "/bad\xff"] as $name => $path) {
            $collection = new RouteCollection();
            $collection->add((string) $name, new Route($path));

            try {
                $this->encode($collection);
                self::fail('Encoding invalid UTF-8 must fail.');
            } catch (\JsonException $exception) {
                self::assertSame(\JSON_ERROR_UTF8, $exception->getCode());
            }
        }
    }

    public function testEncodingIsRepeatable(): void
    {
        $collection = new RouteCollection();
        $collection->add('a', new Route('/a'));

        self::assertSame($this->encode($collection), $this->encode($collection));
    }

    private static function withoutPrecedence(string $json): string
    {
        $stripped = preg_replace('/"precedence": \[[^\]]*\]/', '', $json);
        self::assertIsString($stripped);
        self::assertStringNotContainsString('precedence', $stripped);

        return $stripped;
    }

    private function encode(RouteCollection $collection): string
    {
        return (new RouteSnapshotJsonEncoder())->encode((new RouteSnapshotFactory())->fromRouteCollection($collection));
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $json): array
    {
        $decoded = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        $result = [];
        foreach ($decoded as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }
}
