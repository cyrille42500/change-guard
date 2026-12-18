<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Routing\Snapshot;

use ChangeGuard\Routing\Snapshot\JsonDuplicateMemberDetector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(JsonDuplicateMemberDetector::class)]
final class JsonDuplicateMemberDetectorTest extends TestCase
{
    /**
     * @param list<int|string>|null $path
     */
    #[DataProvider('documents')]
    public function testFindsTheFirstDuplicateMember(string $json, ?array $path): void
    {
        json_decode($json, flags: \JSON_THROW_ON_ERROR);

        self::assertSame($path, (new JsonDuplicateMemberDetector())->find($json));
    }

    /**
     * @return iterable<string, array{string, list<int|string>|null}>
     */
    public static function documents(): iterable
    {
        yield 'scalar' => ['"a"', null];
        yield 'empty object' => ['{}', null];
        yield 'empty array' => ['[]', null];
        yield 'values equal to keys' => ['{"a": "a", "b": "a", "c": ["a", "b"]}', null];
        yield 'same key in sibling and nested objects' => ['{"a": {"a": 1}, "b": {"a": {"a": 2}}}', null];
        yield 'strings after an empty object in an array' => ['[{}, "x", "x"]', null];
        yield 'strings holding structure' => ['{"x": "{\"x\": 1, \"x\": [", "y": "\\\\", "z": "}]:,"}', null];
        yield 'escaped quote in a name' => ['{"a\"": 1, "a": 2}', null];
        yield 'backslashes in names' => ['{"\\\\": 1, "\\\\\\\\": 2}', null];
        yield 'numeric-looking names' => ['{"0": 1, "00": 2, "0.0": 3}', null];
        yield 'literals and numbers' => ['{"a": true, "b": false, "c": null, "d": -1.5e+3}', null];

        yield 'top-level duplicate' => ['{"a": 1, "a": 2}', ['a']];
        yield 'empty name duplicate' => ['{"": 1, "": 2}', ['']];
        yield 'numeric name duplicate' => ['{"0": 1, "0": 2}', ['0']];
        yield 'duplicate after an empty object' => ['{"a": {}, "a": 1}', ['a']];
        yield 'unicode escape' => ['{"a": 1, "\u0061": 2}', ['a']];
        yield 'escaped non-ASCII' => ['{"é": 1, "\u00e9": 2}', ['é']];
        yield 'surrogate pair' => ['{"😀": 1, "\ud83d\ude00": 2}', ['😀']];
        yield 'nested in arrays' => ['{"a": [{}, {"b": {"c": 1, "c": 2}}]}', ['a', 1, 'b', 'c']];
        yield 'object in a top-level array' => ['[0, {"a": 1, "a": 2}]', [1, 'a']];
        yield 'first in document order' => ['{"a": {"b": 1, "b": 2}, "c": 1, "c": 2}', ['a', 'b']];
        yield 'inner before outer' => ['{"a": {"b": 1, "b": 2}, "a": 1}', ['a', 'b']];
        yield 'outer before later inner' => ['{"a": 1, "a": {"b": 1, "b": 2}}', ['a']];
    }

    public function testFindsALateDuplicateInALargeObject(): void
    {
        $members = [];
        for ($index = 0; $index < 50_000; ++$index) {
            $members[] = \sprintf('"k%d": %d', $index, $index);
        }
        $members[] = '"k49999": 0';
        $json = \sprintf('{"routes": [{}, {"names": {%s}}]}', implode(', ', $members));
        json_decode($json, flags: \JSON_THROW_ON_ERROR);

        self::assertSame(['routes', 1, 'names', 'k49999'], (new JsonDuplicateMemberDetector())->find($json));
    }
}
