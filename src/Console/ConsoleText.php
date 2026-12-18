<?php

declare(strict_types=1);

namespace ChangeGuard\Console;

use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Renders untrusted text (names, paths, messages) as one inert console token.
 */
final class ConsoleText
{
    /** One valid UTF-8 sequence, or else one byte (captured): it splits any string. */
    private const string CHARACTER = '/(?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}|(.))/s';

    /** Control (C0, DEL, C1), format (bidi, zero width) and line or paragraph separator characters. */
    private const string UNSAFE = '/^[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]$/u';

    /**
     * Quotes a name, path or value like a JSON string, so that it reads back unambiguously: backslash and double
     * quote are backslash-escaped, other characters as {@see self::escape()}.
     */
    public static function quote(string $value): string
    {
        return OutputFormatter::escape('"'.self::neutralize($value, true).'"');
    }

    /**
     * Makes free text, such as an error message, safe for one console line: control (C0, DEL, C1), format (bidi,
     * zero width) and line or paragraph separator characters become `\uXXXX` (lower-case UTF-16 code units, as JSON
     * writes them), invalid UTF-8 bytes become `\xHH`, then console formatting tags are escaped.
     */
    public static function escape(string $value): string
    {
        return OutputFormatter::escape(self::neutralize($value, false));
    }

    private static function neutralize(string $value, bool $quoted): string
    {
        preg_match_all(self::CHARACTER, $value, $characters, \PREG_SET_ORDER);
        $neutralized = '';
        foreach ($characters as $match) {
            $character = $match[0];
            $neutralized .= match (true) {
                isset($match[1]) => \sprintf('\\x%02x', \ord($character)),
                $quoted && ('"' === $character || '\\' === $character) => '\\'.$character,
                1 === preg_match(self::UNSAFE, $character) => self::unicodeEscape($character),
                default => $character,
            };
        }

        return $neutralized;
    }

    /**
     * @param string $character one valid UTF-8 sequence
     */
    private static function unicodeEscape(string $character): string
    {
        $bytes = array_map(\ord(...), str_split($character));
        $count = \count($bytes);
        $codePoint = 1 === $count ? $bytes[0] : $bytes[0] & (0xFF >> ($count + 1));
        for ($index = 1; $index < $count; ++$index) {
            $codePoint = ($codePoint << 6) | ($bytes[$index] & 0x3F);
        }
        if ($codePoint > 0xFFFF) {
            $codePoint -= 0x10000;

            return \sprintf('\u%04x\u%04x', 0xD800 | ($codePoint >> 10), 0xDC00 | ($codePoint & 0x3FF));
        }

        return \sprintf('\u%04x', $codePoint);
    }
}
