<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Snapshot;

/**
 * Encodes a snapshot as byte-stable, pretty-printed UTF-8 JSON with a trailing newline.
 */
final class RouteSnapshotJsonEncoder
{
    public const string FORMAT = 'change-guard.routes';
    public const int VERSION = 1;

    /** Route fields the snapshot never captures, sorted. */
    public const array NOT_CAPTURED = ['condition', 'defaults', 'host', 'options', 'requirements', 'schemes'];

    private const int FLAGS = \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR;

    /**
     * @throws \JsonException when a name or path is not valid UTF-8
     */
    public function encode(RouteSnapshot $snapshot): string
    {
        $routes = [];
        foreach ($snapshot->routes as $name => $route) {
            $routes[(string) $name] = [
                'path' => $route->path,
                'methods' => $route->methods->isRestricted()
                    ? ['restricted' => true, 'allowed' => $route->methods->allowed()]
                    : ['restricted' => false],
                'controller' => self::controller($route->controller),
            ];
        }

        $aliases = [];
        foreach ($snapshot->aliases as $name => $alias) {
            $aliases[(string) $name] = ['target' => $alias->target, 'target_registered' => $alias->targetRegistered];
        }

        // Maps are cast to objects so that they stay JSON objects when empty or keyed by numeric names.
        return json_encode([
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'not_captured' => self::NOT_CAPTURED,
            'routes' => (object) $routes,
            'aliases' => (object) $aliases,
            'precedence' => $snapshot->precedence,
        ], self::FLAGS)."\n";
    }

    /**
     * @return array<string, string>
     */
    private static function controller(ControllerReference $controller): array
    {
        return match ($controller->status()) {
            ControllerReference::KNOWN => ['status' => ControllerReference::KNOWN, 'identifier' => (string) $controller->identifier()],
            ControllerReference::UNSUPPORTED => ['status' => ControllerReference::UNSUPPORTED, 'kind' => (string) $controller->kind()],
            default => ['status' => ControllerReference::ABSENT],
        };
    }
}
