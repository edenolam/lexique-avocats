<?php

declare(strict_types=1);

namespace App\Presentation\Http;

final class Router
{
    /** @var list<array{method: string, path: string, regex: string, handler: callable(Request): Response}> */
    private array $routes = [];

    /** @param callable(Request): Response $handler */
    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    /** @param callable(Request): Response $handler */
    public function post(string $path, callable $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    /** @param callable(Request): Response $handler */
    public function put(string $path, callable $handler): void
    {
        $this->add('PUT', $path, $handler);
    }

    /** @param callable(Request): Response $handler */
    public function delete(string $path, callable $handler): void
    {
        $this->add('DELETE', $path, $handler);
    }

    public function dispatch(Request $request): Response
    {
        $path = self::normalizePath($request->path);
        $method = $request->method === 'HEAD' ? 'GET' : $request->method;
        foreach ($this->routes as $route) {
            if ($route['method'] !== $method || preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }

            $parameters = array_filter($matches, static fn (string|int $key): bool => is_string($key), ARRAY_FILTER_USE_KEY);

            return ($route['handler'])($request->withRouteParameters($parameters));
        }

        return Response::json(['error' => 'Route introuvable.'], 404);
    }

    /** @param callable(Request): Response $handler */
    private function add(string $method, string $path, callable $handler): void
    {
        $path = self::normalizePath($path);
        $segments = explode('/', trim($path, '/'));
        $patterns = array_map(static function (string $segment): string {
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $segment, $matches) === 1) {
                return sprintf('(?P<%s>[^/]+)', $matches[1]);
            }

            return preg_quote($segment, '~');
        }, $segments);
        $regex = $path === '/' ? '~^/$~' : '~^/' . implode('/', $patterns) . '$~';

        $this->routes[] = compact('method', 'path', 'regex', 'handler');
    }

    private static function normalizePath(string $path): string
    {
        if ($path === '' || $path === '/') {
            return '/';
        }

        return '/' . trim($path, '/');
    }
}
