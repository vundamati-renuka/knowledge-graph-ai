<?php
declare(strict_types=1);

namespace GraphMind\Http;

use GraphMind\Exceptions\HttpException;

/**
 * Tiny router: maps "METHOD /path/{param}" to a handler callable.
 * Routes are matched in the order they are registered.
 */
final class Router
{
    /** @var list<array{method: string, regex: string, handler: callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function patch(string $pattern, callable $handler): void
    {
        $this->add('PATCH', $pattern, $handler);
    }

    public function delete(string $pattern, callable $handler): void
    {
        $this->add('DELETE', $pattern, $handler);
    }

    public function dispatch(Request $request): Response
    {
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path, $matches)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $request->method) {
                continue;
            }

            $params = array_map('urldecode', array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY));
            return ($route['handler'])($request->withParams($params));
        }

        throw $pathMatched
            ? new HttpException('Method not allowed', 405)
            : HttpException::notFound('Route not found');
    }

    private function add(string $method, string $pattern, callable $handler): void
    {
        $regex = preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', rtrim($pattern, '/'));
        $this->routes[] = [
            'method'  => $method,
            'regex'   => '#^' . ($regex === '' ? '/' : $regex) . '$#',
            'handler' => $handler,
        ];
    }
}
