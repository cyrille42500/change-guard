<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Snapshot;

/**
 * A route's controller: a safe normalized identifier when known, otherwise only whether it is absent or the kind
 * of unsupported value, never the value itself.
 */
final readonly class ControllerReference
{
    public const string KNOWN = 'known';
    public const string ABSENT = 'absent';
    public const string UNSUPPORTED = 'unsupported';

    public const string KIND_CLOSURE = 'closure';
    public const string KIND_OBJECT = 'object';
    public const string KIND_ARRAY = 'array';
    public const string KIND_SCALAR = 'scalar';
    public const string KIND_STRING = 'string';

    private const array KINDS = [self::KIND_CLOSURE, self::KIND_OBJECT, self::KIND_ARRAY, self::KIND_SCALAR, self::KIND_STRING];

    /** `Class`, `Class::method`, `service.id` or `service.id::method`, without a leading backslash. */
    private const string IDENTIFIER_PATTERN = '/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*(?:[\\\\.][A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)*(?:::[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)?\z/';

    private function __construct(
        private string $status,
        private ?string $identifier = null,
        private ?string $kind = null,
    ) {
    }

    /**
     * @throws \InvalidArgumentException when the identifier is not a normalized safe identifier
     */
    public static function known(string $identifier): self
    {
        if (!self::isSafeIdentifier($identifier)) {
            throw new \InvalidArgumentException('A known controller needs a normalized `Class`, `Class::method`, `service.id` or `service.id::method` identifier in valid UTF-8.');
        }

        return new self(self::KNOWN, identifier: $identifier);
    }

    public static function absent(): self
    {
        return new self(self::ABSENT);
    }

    /**
     * @throws \InvalidArgumentException when the kind is not one of the KIND_* constants
     */
    public static function unsupported(string $kind): self
    {
        if (!\in_array($kind, self::KINDS, true)) {
            throw new \InvalidArgumentException(\sprintf('An unsupported controller kind must be one of "%s".', implode('", "', self::KINDS)));
        }

        return new self(self::UNSUPPORTED, kind: $kind);
    }

    /**
     * Normalizes a route's `_controller` value; null means the route has none.
     */
    public static function fromRouteValue(mixed $value): self
    {
        if (null === $value) {
            return self::absent();
        }
        if ($value instanceof \Closure) {
            return self::unsupported(self::KIND_CLOSURE);
        }
        if (\is_object($value)) {
            return self::unsupported(self::KIND_OBJECT);
        }
        if (\is_array($value)) {
            if (array_is_list($value) && 2 === \count($value) && \is_string($value[0]) && \is_string($value[1])) {
                return self::fromString($value[0].'::'.$value[1]) ?? self::unsupported(self::KIND_ARRAY);
            }

            return self::unsupported(self::KIND_ARRAY);
        }
        if (\is_string($value)) {
            return self::fromString($value) ?? self::unsupported(self::KIND_STRING);
        }

        return self::unsupported(self::KIND_SCALAR);
    }

    public function status(): string
    {
        return $this->status;
    }

    /**
     * @return string|null set only when the status is known
     */
    public function identifier(): ?string
    {
        return $this->identifier;
    }

    /**
     * @return string|null set only when the status is unsupported
     */
    public function kind(): ?string
    {
        return $this->kind;
    }

    private static function fromString(string $value): ?self
    {
        $identifier = str_starts_with($value, '\\') ? substr($value, 1) : $value;

        return self::isSafeIdentifier($identifier) ? self::known($identifier) : null;
    }

    private static function isSafeIdentifier(string $identifier): bool
    {
        // Valid UTF-8 is required so that the identifier can always be encoded as JSON.
        return 1 === preg_match(self::IDENTIFIER_PATTERN, $identifier) && 1 === preg_match('//u', $identifier);
    }
}
