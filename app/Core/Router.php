<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Router lleuger: rutes amb paràmetres ({id} o {id:\d+}), grups amb prefix
 * i middleware, i noms de ruta per generar URLs.
 */
final class Router
{
    /** @var list<array{method: string, pattern: string, regex: string, params: list<string>, handler: mixed, middleware: list<string>, name: ?string}> */
    private array $routes = [];
    /** @var array<string, int> */
    private array $named = [];
    private string $groupPrefix = '';
    /** @var list<string> */
    private array $groupMiddleware = [];

    /** @param list<string> $middleware */
    public function get(string $pattern, mixed $handler, ?string $name = null, array $middleware = []): self
    {
        return $this->add('GET', $pattern, $handler, $name, $middleware);
    }

    /** @param list<string> $middleware */
    public function post(string $pattern, mixed $handler, ?string $name = null, array $middleware = []): self
    {
        return $this->add('POST', $pattern, $handler, $name, $middleware);
    }

    /**
     * @param list<string> $middleware
     * @param callable(self): void $callback
     */
    public function group(string $prefix, array $middleware, callable $callback): void
    {
        $previousPrefix = $this->groupPrefix;
        $previousMiddleware = $this->groupMiddleware;
        $this->groupPrefix = rtrim($previousPrefix . '/' . trim($prefix, '/'), '/');
        $this->groupMiddleware = array_merge($previousMiddleware, $middleware);
        try {
            $callback($this);
        } finally {
            $this->groupPrefix = $previousPrefix;
            $this->groupMiddleware = $previousMiddleware;
        }
    }

    /** @param list<string> $middleware */
    public function add(string $method, string $pattern, mixed $handler, ?string $name = null, array $middleware = []): self
    {
        $full = Request::normalizePath($this->groupPrefix . '/' . trim($pattern, '/'));
        [$regex, $params] = $this->compile($full);
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $full,
            'regex' => $regex,
            'params' => $params,
            'handler' => $handler,
            'middleware' => array_merge($this->groupMiddleware, $middleware),
            'name' => $name,
        ];
        if ($name !== null) {
            if (isset($this->named[$name])) {
                throw new \LogicException("Nom de ruta duplicat: {$name}");
            }
            $this->named[$name] = array_key_last($this->routes);
        }
        return $this;
    }

    /**
     * Cerca la ruta. Retorna null si no existeix; llança 405 si el camí existeix amb un altre mètode.
     *
     * @return array{handler: mixed, middleware: list<string>, params: array<string, string>}|null
     */
    public function match(string $method, string $path): ?array
    {
        $method = strtoupper($method);
        $lookup = $method === 'HEAD' ? 'GET' : $method;
        $pathMatched = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $m)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $lookup) {
                continue;
            }
            $params = [];
            foreach ($route['params'] as $p) {
                $params[$p] = rawurldecode($m[$p]);
            }
            return ['handler' => $route['handler'], 'middleware' => $route['middleware'], 'params' => $params];
        }
        if ($pathMatched) {
            throw new HttpException(405, 'Mètode no permès');
        }
        return null;
    }

    /** @param array<string, string|int> $params */
    public function url(string $name, array $params = []): string
    {
        if (!isset($this->named[$name])) {
            throw new \InvalidArgumentException("Ruta desconeguda: {$name}");
        }
        $pattern = $this->routes[$this->named[$name]]['pattern'];
        return (string) preg_replace_callback('/\{(\w+)(?::[^}]+)?\}/', function (array $m) use ($params, $name): string {
            if (!array_key_exists($m[1], $params)) {
                throw new \InvalidArgumentException("Falta el paràmetre {$m[1]} per a la ruta {$name}");
            }
            return rawurlencode((string) $params[$m[1]]);
        }, $pattern);
    }

    /** @return array{0: string, 1: list<string>} */
    private function compile(string $pattern): array
    {
        $params = [];
        $regex = '';
        $parts = preg_split('/(\{\w+(?::[^}]+)?\})/', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($parts as $part) {
            if (preg_match('/^\{(\w+)(?::([^}]+))?\}$/', $part, $m)) {
                $params[] = $m[1];
                $regex .= '(?P<' . $m[1] . '>' . ($m[2] ?? '[^/]+') . ')';
            } else {
                $regex .= preg_quote($part, '#');
            }
        }
        return ['#^' . $regex . '$#u', $params];
    }
}
