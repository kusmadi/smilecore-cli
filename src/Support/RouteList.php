<?php

declare(strict_types=1);

namespace SmileCore\Cli\Support;

use Closure;
use SmileCore\Routing\Router;

/**
 * Formats registered routes for `smile route:list` (table and JSON forms).
 */
final class RouteList
{
    /**
     * @return list<array{method: string, uri: string, name: string, middleware: string, action: string}>
     */
    public static function rows(Router $router): array
    {
        $rows = [];

        foreach ($router->routes() as $route) {
            $middleware = array_map(
                static fn (mixed $entry): string => is_string($entry) ? self::shortName($entry) : get_debug_type($entry),
                $route->middlewareList(),
            );

            $rows[] = [
                'method' => $route->method,
                'uri' => $route->path,
                'name' => $route->getName() ?? '-',
                'middleware' => $middleware === [] ? '-' : implode(', ', $middleware),
                'action' => self::describeAction($route->action),
            ];
        }

        return $rows;
    }

    private static function describeAction(mixed $action): string
    {
        if ($action instanceof Closure) {
            return 'Closure';
        }

        if (is_string($action)) {
            return $action;
        }

        if (
            is_array($action)
            && array_key_exists(0, $action)
            && array_key_exists(1, $action)
            && is_string($action[0])
            && is_string($action[1])
        ) {
            return $action[0] . '@' . $action[1];
        }

        return get_debug_type($action);
    }

    private static function shortName(string $class): string
    {
        $position = strrpos($class, '\\');

        return $position === false ? $class : substr($class, $position + 1);
    }
}
