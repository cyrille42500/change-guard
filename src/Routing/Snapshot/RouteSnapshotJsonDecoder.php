<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Snapshot;

/**
 * Decodes a `change-guard.routes` version 1 document, accepting only the exact shape the encoder writes.
 */
final class RouteSnapshotJsonDecoder
{
    private const int DEPTH = 16;

    private const array TOP_LEVEL_KEYS = ['format', 'version', 'not_captured', 'routes', 'aliases', 'precedence'];
    private const array ROUTE_KEYS = ['path', 'methods', 'controller'];
    private const array ALIAS_KEYS = ['target', 'target_registered'];

    /**
     * @throws InvalidRouteSnapshotException when the input is not a valid version 1 snapshot
     */
    public function decode(string $json): RouteSnapshot
    {
        try {
            // Objects stay stdClass so that `{}` and `[]` remain distinguishable.
            $document = json_decode($json, false, self::DEPTH, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new InvalidRouteSnapshotException('$', 'not valid JSON', $exception);
        }

        // Format and version come first so that another format or version is reported as such, whatever its shape.
        $document = self::object($document, '$');
        if (RouteSnapshotJsonEncoder::FORMAT !== ($document['format'] ?? null)) {
            throw new InvalidRouteSnapshotException('format', \sprintf('must be "%s"', RouteSnapshotJsonEncoder::FORMAT));
        }
        if (RouteSnapshotJsonEncoder::VERSION !== ($document['version'] ?? null)) {
            throw new InvalidRouteSnapshotException('version', \sprintf('must be the integer %d', RouteSnapshotJsonEncoder::VERSION));
        }
        self::keys($document, '$', self::TOP_LEVEL_KEYS);
        if (RouteSnapshotJsonEncoder::NOT_CAPTURED !== $document['not_captured']) {
            throw new InvalidRouteSnapshotException('not_captured', \sprintf('must be the version %d list', RouteSnapshotJsonEncoder::VERSION));
        }

        $routes = [];
        foreach (self::object($document['routes'], 'routes') as $name => $route) {
            $routes[$name] = self::route($route, 'routes.'.self::segment((string) $name));
        }

        $aliases = [];
        foreach (self::object($document['aliases'], 'aliases') as $name => $alias) {
            $location = 'aliases.'.self::segment((string) $name);
            $aliases[$name] = $entry = self::alias($alias, $location);
            if (\array_key_exists($name, $routes)) {
                throw new InvalidRouteSnapshotException($location, 'is also recorded as a route');
            }
            if ($entry->targetRegistered !== \array_key_exists($entry->target, $routes)) {
                throw new InvalidRouteSnapshotException($location.'.target_registered', 'disagrees with the recorded routes');
            }
        }

        $precedence = self::stringList($document['precedence'], 'precedence');
        $names = array_map(strval(...), array_keys($routes));
        $sorted = $precedence;
        sort($names, \SORT_STRING);
        sort($sorted, \SORT_STRING);
        if ($names !== $sorted) {
            throw new InvalidRouteSnapshotException('precedence', 'must list every route name exactly once and nothing else');
        }

        // The checks above enforce the snapshot invariants, so the constructor cannot refuse these values.
        return new RouteSnapshot($routes, $aliases, $precedence);
    }

    private static function route(mixed $value, string $location): RouteEntry
    {
        $route = self::object($value, $location, self::ROUTE_KEYS);

        return new RouteEntry(
            self::string($route['path'], $location.'.path'),
            self::methods($route['methods'], $location.'.methods'),
            self::controller($route['controller'], $location.'.controller'),
        );
    }

    private static function methods(mixed $value, string $location): HttpMethods
    {
        $methods = self::object($value, $location);
        $restricted = $methods['restricted'] ?? null;
        if (!\is_bool($restricted)) {
            throw new InvalidRouteSnapshotException($location.'.restricted', 'must be a boolean');
        }
        if (!$restricted) {
            self::keys($methods, $location, ['restricted']);

            return HttpMethods::unrestricted();
        }

        self::keys($methods, $location, ['restricted', 'allowed']);
        $allowed = self::stringList($methods['allowed'], $location.'.allowed');
        if ([] === $allowed) {
            throw new InvalidRouteSnapshotException($location.'.allowed', 'must not be empty when restricted');
        }
        $normalized = HttpMethods::fromDeclared($allowed);
        if ($normalized->allowed() !== $allowed) {
            throw new InvalidRouteSnapshotException($location.'.allowed', 'must be upper-cased, unique and sorted byte-wise');
        }

        return $normalized;
    }

    private static function controller(mixed $value, string $location): ControllerReference
    {
        $controller = self::object($value, $location);
        $status = $controller['status'] ?? null;

        switch ($status) {
            case ControllerReference::KNOWN:
                self::keys($controller, $location, ['status', 'identifier']);
                try {
                    return ControllerReference::known(self::string($controller['identifier'], $location.'.identifier'));
                } catch (\InvalidArgumentException $exception) {
                    throw new InvalidRouteSnapshotException($location.'.identifier', 'must be a normalized controller identifier', $exception);
                }
            case ControllerReference::ABSENT:
                self::keys($controller, $location, ['status']);

                return ControllerReference::absent();
            case ControllerReference::UNSUPPORTED:
                self::keys($controller, $location, ['status', 'kind']);
                try {
                    return ControllerReference::unsupported(self::string($controller['kind'], $location.'.kind'));
                } catch (\InvalidArgumentException $exception) {
                    throw new InvalidRouteSnapshotException($location.'.kind', 'must be a known unsupported controller kind', $exception);
                }
            default:
                throw new InvalidRouteSnapshotException($location.'.status', \sprintf('must be "%s", "%s" or "%s"', ControllerReference::KNOWN, ControllerReference::ABSENT, ControllerReference::UNSUPPORTED));
        }
    }

    private static function alias(mixed $value, string $location): AliasEntry
    {
        $alias = self::object($value, $location, self::ALIAS_KEYS);
        if (!\is_bool($alias['target_registered'])) {
            throw new InvalidRouteSnapshotException($location.'.target_registered', 'must be a boolean');
        }

        return new AliasEntry(self::string($alias['target'], $location.'.target'), $alias['target_registered']);
    }

    /**
     * @param list<string>|null $keys the exact keys required, or null for any keys
     *
     * @return array<string, mixed>
     */
    private static function object(mixed $value, string $location, ?array $keys = null): array
    {
        if (!$value instanceof \stdClass) {
            throw new InvalidRouteSnapshotException($location, 'must be a JSON object');
        }

        $properties = [];
        foreach (get_object_vars($value) as $key => $property) {
            $properties[(string) $key] = $property;
        }
        if (null !== $keys) {
            self::keys($properties, $location, $keys);
        }

        return $properties;
    }

    /**
     * @param array<array-key, mixed> $properties
     * @param list<string>            $keys
     */
    private static function keys(array $properties, string $location, array $keys): void
    {
        $prefix = '$' === $location ? '' : $location.'.';
        foreach ($keys as $key) {
            if (!\array_key_exists($key, $properties)) {
                throw new InvalidRouteSnapshotException($prefix.$key, 'is missing');
            }
        }
        foreach (array_keys($properties) as $key) {
            if (!\in_array((string) $key, $keys, true)) {
                throw new InvalidRouteSnapshotException($prefix.self::segment((string) $key), 'is not allowed');
            }
        }
    }

    /**
     * Quotes a document-supplied key as a JSON string, so that quotes and control characters cannot distort the location.
     */
    private static function segment(string $key): string
    {
        try {
            return json_encode($key, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return '<invalid UTF-8>';
        }
    }

    private static function string(mixed $value, string $location): string
    {
        if (!\is_string($value)) {
            throw new InvalidRouteSnapshotException($location, 'must be a string');
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $value, string $location): array
    {
        if (!\is_array($value)) {
            throw new InvalidRouteSnapshotException($location, 'must be a JSON array');
        }
        $list = [];
        foreach ($value as $index => $item) {
            if (!\is_string($item)) {
                throw new InvalidRouteSnapshotException($location.'.'.$index, 'must be a string');
            }
            $list[] = $item;
        }

        return $list;
    }
}
