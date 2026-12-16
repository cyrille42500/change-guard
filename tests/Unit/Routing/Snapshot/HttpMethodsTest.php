<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Routing\Snapshot;

use ChangeGuard\Routing\Snapshot\HttpMethods;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HttpMethods::class)]
final class HttpMethodsTest extends TestCase
{
    public function testDeclaredMethodsAreUpperCasedDeduplicatedAndSorted(): void
    {
        $methods = HttpMethods::fromDeclared(['post', 'GET', 'get']);

        self::assertTrue($methods->isRestricted());
        self::assertSame(['GET', 'POST'], $methods->allowed());
    }

    public function testSortingIsByteWise(): void
    {
        self::assertSame(['DELETE', 'PATCH', 'PURGE', 'Z'], HttpMethods::fromDeclared(['z', 'purge', 'PATCH', 'delete'])->allowed());
    }

    public function testNoDeclaredMethodMeansUnrestricted(): void
    {
        $methods = HttpMethods::fromDeclared([]);

        self::assertFalse($methods->isRestricted());
        self::assertSame([], $methods->allowed());
        self::assertFalse(HttpMethods::unrestricted()->isRestricted());
    }
}
