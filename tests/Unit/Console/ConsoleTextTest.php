<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Console;

use ChangeGuard\Console\ConsoleText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Formatter\OutputFormatter;

#[CoversClass(ConsoleText::class)]
final class ConsoleTextTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function displayedQuotes(): iterable
    {
        yield 'plain' => ['product_show', '"product_show"'];
        yield 'empty' => ['', '""'];
        yield 'non-ASCII kept' => ['café/日本', '"café/日本"'];
        yield 'quote and backslash' => ['a"b\c', '"a\"b\\\\c"'];
        yield 'trailing backslash' => ['a\\', '"a\\\\"'];
        yield 'console tags' => ['<error>x</>', '"<error>x</>"'];
        yield 'escaped-looking tag' => ['\<info>x', '"\\\\<info>x"'];
        yield 'closing tag only' => ['</>', '"</>"'];
        yield 'line feed' => ["a\nb", '"a\u000ab"'];
        yield 'carriage return' => ["a\rb", '"a\u000db"'];
        yield 'tab' => ["a\tb", '"a\u0009b"'];
        yield 'NUL' => ["a\0b", '"a\u0000b"'];
        yield 'ANSI escape' => ["\e[31mred", '"\u001b[31mred"'];
        yield 'DEL' => ["a\x7Fb", '"a\u007fb"'];
        yield 'C1 NEL' => ["a\u{85}b", '"a\u0085b"'];
        yield 'C1 CSI' => ["a\u{9B}31m", '"a\u009b31m"'];
        yield 'bidi override' => ["a\u{202E}b", '"a\u202eb"'];
        yield 'bidi isolate' => ["a\u{2066}b", '"a\u2066b"'];
        yield 'zero width space' => ["a\u{200B}b", '"a\u200bb"'];
        yield 'byte order mark' => ["\u{FEFF}a", '"\ufeffa"'];
        yield 'line separator' => ["a\u{2028}b", '"a\u2028b"'];
        yield 'paragraph separator' => ["a\u{2029}b", '"a\u2029b"'];
        yield 'astral format character' => ["a\u{E0001}b", '"a\udb40\udc01b"'];
        yield 'astral letter kept' => ["a\u{1F600}b", "\"a\u{1F600}b\""];
        yield 'invalid byte' => ["a\xFFb", '"a\xffb"'];
        yield 'truncated sequence' => ["a\xC3", '"a\xc3"'];
        yield 'overlong encoding' => ["\xC0\xAF", '"\xc0\xaf"'];
        yield 'UTF-16 surrogate' => ["\xED\xA0\x80", '"\xed\xa0\x80"'];
        yield 'above U+10FFFF' => ["\xF4\x90\x80\x80", '"\xf4\x90\x80\x80"'];
    }

    #[DataProvider('displayedQuotes')]
    public function testQuoteDisplaysTheValueEscapedOnOneLine(string $value, string $displayed): void
    {
        $quoted = ConsoleText::quote($value);

        self::assertSame($displayed, (new OutputFormatter(false))->format($quoted));
        self::assertSame($displayed, (new OutputFormatter(true))->format($quoted));
        self::assertDoesNotMatchRegularExpression('/[\x00-\x1F\x7F]/', $quoted);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function displayedEscapes(): iterable
    {
        yield 'plain' => ['Path changed.', 'Path changed.'];
        yield 'JSON-quoted location kept' => ['routes."a\u000a".methods', 'routes."a\u000a".methods'];
        yield 'console tags' => ['<error>x</> <info>', '<error>x</> <info>'];
        yield 'backslash before a tag' => ['a\\<b> c', 'a\\<b> c'];
        yield 'trailing backslash' => ['a\\', 'a\\'];
        yield 'line breaks and ANSI' => ["a\n\r\e[31m", 'a\u000a\u000d\u001b[31m'];
        yield 'DEL, C1 and bidi' => ["\x7F\u{85}\u{202E}", '\u007f\u0085\u202e'];
        yield 'invalid byte' => ["a\xFF", 'a\xff'];
    }

    #[DataProvider('displayedEscapes')]
    public function testEscapeDisplaysFreeTextOnOneLine(string $value, string $displayed): void
    {
        $escaped = ConsoleText::escape($value);

        self::assertSame($displayed, (new OutputFormatter(false))->format($escaped));
        self::assertSame($displayed, (new OutputFormatter(true))->format($escaped));
    }

    #[DataProvider('displayedQuotes')]
    public function testDisplayedValidUtf8RoundTripsAsJson(string $value, string $displayed): void
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            $this->expectNotToPerformAssertions();

            return;
        }

        self::assertSame($value, json_decode($displayed, flags: \JSON_THROW_ON_ERROR));
    }

    public function testEveryC0C1AndDelCharacterIsEscaped(): void
    {
        $formatter = new OutputFormatter(true);
        foreach ([...range(0x00, 0x1F), ...range(0x7F, 0x9F)] as $codePoint) {
            self::assertSame(\sprintf('"\u%04x"', $codePoint), $formatter->format(ConsoleText::quote(mb_chr($codePoint, 'UTF-8'))));
        }
    }

    public function testQuotesALongValidValueWithMemoryProportionalToIt(): void
    {
        $value = str_repeat("route_\"\n\u{202E}日", 64 * 1024); // 1 MiB

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $quoted = ConsoleText::quote($value);
        $growth = memory_get_peak_usage() - $before;

        self::assertSame('"'.str_repeat('route_\"\u000a\u202e日', 64 * 1024).'"', $quoted);
        self::assertLessThan(8 * 1024 * 1024, $growth);
    }

    public function testEscapesALongInvalidUtf8ValueWithMemoryProportionalToIt(): void
    {
        $value = str_repeat("a\xFF\u{85}\xC3", 256 * 1024); // 1.25 MiB

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $escaped = ConsoleText::escape($value);
        $growth = memory_get_peak_usage() - $before;

        self::assertSame(str_repeat('a\xff\u0085\xc3', 256 * 1024), $escaped);
        self::assertLessThan(16 * 1024 * 1024, $growth);
    }
}
