<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Snapshot;

/**
 * HTTP methods a route accepts: unrestricted, or a normalized (upper-cased, unique, byte-sorted) list.
 */
final readonly class HttpMethods
{
    /**
     * @param list<string>|null $allowed
     */
    private function __construct(private ?array $allowed)
    {
    }

    public static function unrestricted(): self
    {
        return new self(null);
    }

    /**
     * @param array<string> $methods declared methods; an empty list means no restriction
     */
    public static function fromDeclared(array $methods): self
    {
        if ([] === $methods) {
            return self::unrestricted();
        }

        $allowed = array_values(array_unique(array_map(strtoupper(...), $methods)));
        usort($allowed, strcmp(...));

        return new self($allowed);
    }

    public function isRestricted(): bool
    {
        return null !== $this->allowed;
    }

    /**
     * @return list<string> empty when unrestricted
     */
    public function allowed(): array
    {
        return $this->allowed ?? [];
    }
}
