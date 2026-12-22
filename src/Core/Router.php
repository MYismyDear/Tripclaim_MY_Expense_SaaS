<?php

declare(strict_types=1);

namespace TripClaim\Core;

/**
 * Lightweight HTTP router with parameter extraction and per-route middleware pipelines.
 */
final class Router
{
    /** @var array<int, array{method: string, pattern: string, regex: string, handler: callable, middleware: array<int, callable>}> */
    private array $routes = [];

    /**
     * @param array<int, callable> $middleware
     */
    public function add(string $method, string $pattern, callable $handler, array $middleware = []): void
    {
        $normalized = '/' . ltrim($pattern, '/');
        if ($normalized !== '/' && str_ends_with($normalized, '/')) {
            $normalized = rtrim($normalized, '/');
        }

        $regex = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $normalized);
        $regex = '#^' . $regex . '$#';

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normalized,
            'regex' => $regex,
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function get(string $pattern, callable $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    public function post(string $pattern, callable $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    public function put(string $pattern, callable $handler, array $middleware = []): void
    {
        $this->add('PUT', $pattern, $handler, $middleware);
    }

    public function delete(string $pattern, callable $handler, array $middleware = []): void
    {
        $this->add('DELETE', $pattern, $handler, $middleware);
    }

    public function dispatch(Request $request): Response
    {
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path(), $matches)) {
                continue;
            }

            $pathMatched = true;
            if ($route['method'] !== $request->method()) {
                continue;
            }

            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }

            $next = static fn(Request $req): Response => ($route['handler'])($req, $params);
            foreach (array_reverse($route['middleware']) as $mw) {
                $currentNext = $next;
                $next = static fn(Request $req): Response => $mw($req, $currentNext);
            }

            return $next($request);
        }

        if ($pathMatched) {
            return $request->expectsJson()
                ? Response::json(['success' => false, 'error' => 'Method not allowed'], 405)
                : Response::html('<h1>405 Method Not Allowed</h1>', 405);
        }

        return $request->expectsJson()
            ? Response::json(['success' => false, 'error' => 'Resource not found'], 404)
            : Response::html('<h1>404 Not Found</h1>', 404);
    }
}
