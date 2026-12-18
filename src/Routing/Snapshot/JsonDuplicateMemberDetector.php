<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Snapshot;

/**
 * Finds the first object member, in document order, whose name repeats an earlier member of the same object.
 *
 * json_decode() keeps the last of duplicate members silently; this scan sees them all. Names are compared after JSON
 * unescaping, so `"a"` and `"\u0061"` are the same name.
 *
 * @internal
 */
final class JsonDuplicateMemberDetector
{
    /**
     * @param string $json a document that json_decode() has already accepted
     *
     * @return list<int|string>|null the path to the duplicate member, its name last (array indexes as integers), or
     *                               null when every object has unique member names
     */
    public function find(string $json): ?array
    {
        // One entry per open container, in three parallel stacks written in place by index (no frame copy, so a
        // large object stays linear): whether it is an object, an object's member names so far, and its current
        // member name or array index.
        /** @var list<bool> $isObject */
        $isObject = [];
        /** @var list<array<array-key, true>> $names */
        $names = [];
        /** @var list<int|string> $at */
        $at = [];
        $top = -1;
        $expectName = false;
        $length = \strlen($json);

        for ($offset = 0; $offset < $length; ++$offset) {
            $byte = $json[$offset];
            if ('"' === $byte) {
                $end = self::stringEnd($json, $offset);
                // A name is expected only right after `{` or after `,` in an object, so the top entry is that object.
                if ($expectName) {
                    $name = json_decode(substr($json, $offset, $end - $offset + 1), false, 1, \JSON_THROW_ON_ERROR);
                    \assert(\is_string($name));
                    if (isset($names[$top][$name])) {
                        return [...\array_slice($at, 0, $top), $name];
                    }
                    $names[$top][$name] = true;
                    $at[$top] = $name;
                    $expectName = false;
                }
                $offset = $end;
            } elseif ('{' === $byte || '[' === $byte) {
                ++$top;
                $isObject[$top] = '{' === $byte;
                $names[$top] = [];
                $at[$top] = '{' === $byte ? '' : 0;
                $expectName = '{' === $byte;
            } elseif ('}' === $byte || ']' === $byte) {
                // The closed container's names are released; its other entries are overwritten when the next one opens.
                $names[$top] = [];
                --$top;
                // An empty object leaves its `{` expecting a name.
                $expectName = false;
            } elseif (',' === $byte && $top >= 0) {
                if ($isObject[$top]) {
                    $expectName = true;
                } else {
                    $at[$top] = (int) $at[$top] + 1;
                }
            }
            // Whitespace, `:`, numbers and literals carry no structure the scan needs.
        }

        return null;
    }

    /**
     * @return int the offset of the closing quote of the string that opens at $offset
     */
    private static function stringEnd(string $json, int $offset): int
    {
        $position = $offset + 1;
        while (true) {
            $position += strcspn($json, '"\\', $position);
            if ('"' === $json[$position]) {
                return $position;
            }
            // Skip the backslash and the byte it escapes; a `\uXXXX` escape has no quote or backslash after `u`.
            $position += 2;
        }
    }
}
