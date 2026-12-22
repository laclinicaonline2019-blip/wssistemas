<?php
declare(strict_types=1);

final class Router
{
    private array $routes = [];

    public function get(string $path, callable|array $handler): void { $this->add('GET', $path, $handler); }
    public function post(string $path, callable|array $handler): void { $this->add('POST', $path, $handler); }

    private function add(string $method, string $path, callable|array $handler): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', rtrim($path, '/') ?: '/') . '$#';
        $this->routes[] = [$method, $regex, $handler];
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $basePath = rtrim((string)parse_url(base_url(), PHP_URL_PATH), '/');
        if ($basePath !== '' && str_starts_with($path, $basePath)) $path = substr($path, strlen($basePath));
        $path = '/' . trim(rawurldecode($path), '/');

        foreach ($this->routes as [$m, $regex, $handler]) {
            if ($m !== $method) continue;
            if (!preg_match($regex, $path, $mt)) continue;
            $params = array_filter($mt, 'is_string', ARRAY_FILTER_USE_KEY);
            if ($method === 'POST' && !str_starts_with($path, '/webhook/')) csrf_check();
            if (is_array($handler)) {
                [$class, $fn] = $handler;
                (new $class())->$fn(...array_values($params));
            } else {
                $handler(...array_values($params));
            }
            return;
        }
        abort(404);
    }
}
