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
        // One frame per open container: an object's member names so far and current member, or an array's current index.
        /** @var list<array{object: bool, names: array<array-key, true>, at: int|string}> $stack */
        $stack = [];
        $expectName = false;
        $length = \strlen($json);

        for ($offset = 0; $offset < $length; ++$offset) {
            $byte = $json[$offset];
            if ('"' === $byte) {
                $end = self::stringEnd($json, $offset);
                // A name is expected only right after `{` or after `,` in an object, so the top frame is that object.
                if ($expectName) {
                    $top = \count($stack) - 1;
                    $name = json_decode(substr($json, $offset, $end - $offset + 1), false, 1, \JSON_THROW_ON_ERROR);
                    \assert(\is_string($name));
                    $frame = $stack[$top];
                    if (isset($frame['names'][$name])) {
                        return [...array_map(static fn (array $parent): int|string => $parent['at'], \array_slice($stack, 0, $top)), $name];
                    }
                    $frame['names'][$name] = true;
                    $frame['at'] = $name;
                    $stack[$top] = $frame;
                    $expectName = false;
                }
                $offset = $end;
            } elseif ('{' === $byte) {
                $stack[] = ['object' => true, 'names' => [], 'at' => ''];
                $expectName = true;
            } elseif ('[' === $byte) {
                $stack[] = ['object' => false, 'names' => [], 'at' => 0];
            } elseif ('}' === $byte || ']' === $byte) {
                array_pop($stack);
                // An empty object leaves its `{` expecting a name.
                $expectName = false;
            } elseif (',' === $byte && null !== ($top = array_key_last($stack))) {
                if (!$stack[$top]['object']) {
                    $stack[$top]['at'] = (int) $stack[$top]['at'] + 1;
                } else {
                    $expectName = true;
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
