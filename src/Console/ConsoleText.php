<?php

declare(strict_types=1);

namespace ChangeGuard\Console;

use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Renders untrusted text (names, paths, messages) as one inert console token.
 */
final class ConsoleText
{
    /** A run of valid UTF-8 sequences, or else one invalid byte (captured): it splits any string without /u. */
    private const string RUN = '/(?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})++|(.)/s';

    /** Control (C0, DEL, C1), format (bidi, zero width) and line or paragraph separator characters. */
    private const string UNSAFE = '/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]/u';

    /** The unsafe characters, double quote and backslash. */
    private const string UNSAFE_OR_QUOTING = '/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}"\\\\]/u';

    /**
     * Quotes a name, path or value like a JSON string, so that it reads back unambiguously: backslash and double
     * quote are backslash-escaped, other characters as {@see self::escape()}.
     */
    public static function quote(string $value): string
    {
        return self::escapeTags('"'.self::neutralize($value, true).'"');
    }

    /**
     * Escapes every `<` and `>`, also after a backslash, which `OutputFormatter::escape()` leaves unescaped before
     * symfony/console 7.4.24 and 8.0.x, so that the text displays the same on every supported version.
     */
    private static function escapeTags(string $text): string
    {
        return OutputFormatter::escapeTrailingBackslash(str_replace(['<', '>'], ['\\<', '\\>'], $text));
    }

    /**
     * Makes free text, such as an error message, safe for one console line: control (C0, DEL, C1), format (bidi,
     * zero width) and line or paragraph separator characters become `\uXXXX` (lower-case UTF-16 code units, as JSON
     * writes them), invalid UTF-8 bytes become `\xHH`, then console formatting tags are escaped.
     */
    public static function escape(string $value): string
    {
        return self::escapeTags(self::neutralize($value, false));
    }

    /**
     * Only the characters to escape are matched, so memory stays proportional to the value.
     */
    private static function neutralize(string $value, bool $quoted): string
    {
        if (1 === preg_match('//u', $value)) {
            return self::neutralizeValid($value, $quoted);
        }

        return self::replace(self::RUN, static fn (array $match): string => isset($match[1])
            ? \sprintf('\\x%02x', \ord($match[1]))
            : self::neutralizeValid($match[0], $quoted), $value);
    }

    /**
     * @param string $value valid UTF-8
     */
    private static function neutralizeValid(string $value, bool $quoted): string
    {
        return self::replace($quoted ? self::UNSAFE_OR_QUOTING : self::UNSAFE, static fn (array $match): string => match ($match[0]) {
            '"', '\\' => '\\'.$match[0],
            default => self::unicodeEscape($match[0]),
        }, $value);
    }

    /**
     * @param callable(array<array-key, string>): string $callback
     */
    private static function replace(string $pattern, callable $callback, string $value): string
    {
        $replaced = preg_replace_callback($pattern, $callback, $value);
        if (null === $replaced) {
            throw new \RuntimeException('Text cannot be escaped: '.preg_last_error_msg());
        }

        return $replaced;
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
