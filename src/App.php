<?php

declare(strict_types=1);

namespace Dasintranet\Framework;

use InvalidArgumentException;
use ReflectionMethod;
use RuntimeException;
use Throwable;

class App
{
    private static array $routes = [];
    private static array $groups = [];
    private static array $stack = [];
    private static array $globalMiddleware = [];
    private static array $namedMiddleware = [];
    private static string $basePath = '';
    private static bool $debug = false;
    private static mixed $errorHandler = null;
    private static ?array $cors = null;

    public static function getViews(): string { return View::getPath(); }
    public static function setViews(string $path): void { View::setPath($path); }
    public static function get(string $uri, $callback): object { return self::addRoute('GET', $uri, $callback); }
    public static function post(string $uri, $callback): object { return self::addRoute('POST', $uri, $callback); }
    public static function put(string $uri, $callback): object { return self::addRoute('PUT', $uri, $callback); }
    public static function patch(string $uri, $callback): object { return self::addRoute('PATCH', $uri, $callback); }
    public static function delete(string $uri, $callback): object { return self::addRoute('DELETE', $uri, $callback); }
    public static function head(string $uri, $callback): object { return self::addRoute('HEAD', $uri, $callback); }
    public static function options(string $uri, $callback): object { return self::addRoute('OPTIONS', $uri, $callback); }

    public static function setBasePath(string $path): void { self::$basePath = rtrim('/' . trim($path, '/'), '/'); }
    public static function debug(bool $enabled): void { self::$debug = $enabled; }
    public static function errorHandler(callable $handler): void { self::$errorHandler = $handler; }
    public static function middleware(string|callable $name, ?callable $callback = null): void
    {
        if ($callback !== null && is_string($name)) {
            self::$namedMiddleware[$name] = $callback;
        } elseif (is_callable($name) && $callback === null) {
            self::$globalMiddleware[] = $name;
        } else {
            throw new InvalidArgumentException('Invalid middleware registration.');
        }
    }

    public static function group(string $prefix, callable $register): object
    {
        $id = count(self::$groups);
        self::$groups[$id] = ['prefix' => trim($prefix, '/'), 'middleware' => []];
        self::$stack[] = $id;
        try {
            $register();
        } finally {
            array_pop(self::$stack);
        }
        return self::handle(static function (string $operation, mixed ...$args) use ($id): void {
            if ($operation !== 'middleware') {
                throw new InvalidArgumentException('Only middleware can be assigned to groups.');
            }
            self::$groups[$id]['middleware'] = array_merge(self::$groups[$id]['middleware'], $args);
        });
    }

    private static function handle(callable $apply): object
    {
        return new class($apply) {
            public function __construct(private $apply) {}
            public function middleware(string|callable ...$middleware): self { ($this->apply)('middleware', ...$middleware); return $this; }
            public function where(string $parameter, string $regex): self { ($this->apply)('where', $parameter, $regex); return $this; }
            public function name(string $name): self { ($this->apply)('name', $name); return $this; }
        };
    }

    private static function addRoute(string $method, string $uri, mixed $callback): object
    {
        if (!is_callable($callback)) {
            if (!is_array($callback) || count($callback) !== 2 || !is_string($callback[0]) || !is_string($callback[1]) || !method_exists($callback[0], $callback[1]) || !(new ReflectionMethod($callback[0], $callback[1]))->isPublic()) {
                throw new InvalidArgumentException('Invalid route callback.');
            }
        }
        $prefix = array_map(static fn ($id) => self::$groups[$id]['prefix'], self::$stack);
        $route = implode('/', array_filter([...$prefix, trim($uri, '/')], static fn ($p) => $p !== ''));
        if (isset(self::$routes[$method][$route])) {
            throw new InvalidArgumentException('Duplicate route: ' . $method . ' /' . $route);
        }
        $entry = ['route' => $route, 'callback' => $callback, 'groups' => self::$stack, 'middleware' => [], 'constraints' => [], 'name' => null];
        $entry['pattern'] = self::pattern($route, []);
        $entry['dynamic'] = str_contains($route, '{');
        self::$routes[$method][$route] = $entry;
        return self::handle(static function (string $operation, mixed ...$args) use ($method, $route): void {
            $entry =& self::$routes[$method][$route];
            if ($operation === 'middleware') {
                $entry['middleware'] = array_merge($entry['middleware'], $args);
            } elseif ($operation === 'name') {
                foreach (self::$routes as $routes) {
                    foreach ($routes as $other) {
                        if ($other['name'] === $args[0]) {
                            throw new InvalidArgumentException('Duplicate route name.');
                        }
                    }
                }
                $entry['name'] = $args[0];
            } elseif ($operation === 'where') {
                [$parameter, $regex] = $args;
                if (!str_contains($route, '{' . $parameter . '}')) {
                    throw new InvalidArgumentException('Unknown route parameter.');
                }
                $constraints = $entry['constraints'];
                $constraints[$parameter] = $regex;
                $entry['pattern'] = self::pattern($route, $constraints);
                $entry['constraints'] = $constraints;
            }
        });
    }

    private static function pattern(string $route, array $constraints): string
    {
        $parts = preg_split('/(\{[a-zA-Z_][a-zA-Z_0-9]*\})/', $route, -1, PREG_SPLIT_DELIM_CAPTURE);
        $pattern = '';
        $seen = [];
        foreach ($parts as $part) {
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z_0-9]*)\}$/D', $part, $m)) {
                if (isset($seen[$m[1]])) { throw new InvalidArgumentException('Duplicate route parameter.'); }
                $seen[$m[1]] = true;
                $pattern .= '(?P<' . $m[1] . '>' . ($constraints[$m[1]] ?? '[^/]+') . ')';
            } else {
                if (strpbrk($part, '{}') !== false) { throw new InvalidArgumentException('Invalid route template.'); }
                $pattern .= preg_quote($part, '~');
            }
        }
        $pattern = '~^' . $pattern . '$~D';
        if (@preg_match($pattern, '') === false) { throw new InvalidArgumentException('Invalid route constraint.'); }
        return $pattern;
    }

    public static function url(string $name, array $params = []): string
    {
        foreach (self::$routes as $routes) {
            foreach ($routes as $entry) {
                if ($entry['name'] !== $name) { continue; }
                $decoded = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z_0-9]*)\}/', static function ($m) use ($params) {
                    $value = (string) ($params[$m[1]] ?? throw new InvalidArgumentException('Missing route parameter.'));
                    if ($value === '' || str_contains($value, '/') || str_contains($value, "\0")) { throw new InvalidArgumentException('Invalid route parameter.'); }
                    return $value;
                }, $entry['route']);
                if (!preg_match($entry['pattern'], $decoded)) { throw new InvalidArgumentException('Route parameter does not match constraint.'); }
                return self::$basePath . '/' . implode('/', array_map('rawurlencode', explode('/', $decoded)));
            }
        }
        throw new InvalidArgumentException('Unknown route name.');
    }

    private static function matches(string $method, string $path): ?array
    {
        $routes = self::$routes[$method] ?? [];
        if (isset($routes[$path]) && !$routes[$path]['dynamic']) { return [$routes[$path], []]; }
        foreach ($routes as $entry) {
            if ($entry['dynamic'] && preg_match($entry['pattern'], $path, $m)) {
                preg_match_all('/\{([a-zA-Z_][a-zA-Z_0-9]*)\}/', $entry['route'], $names);
                return [$entry, array_map(static fn ($n) => $m[$n], $names[1])];
            }
        }
        return null;
    }

    public static function cors(array $config): void
    {
        $config += ['origins' => [], 'methods' => ['GET','POST','PUT','PATCH','DELETE','HEAD','OPTIONS'], 'headers' => ['Content-Type','Authorization'], 'credentials' => false, 'max_age' => 600];
        foreach (['origins', 'methods', 'headers'] as $key) {
            if (!is_array($config[$key])) { throw new InvalidArgumentException('Invalid CORS configuration.'); }
            foreach ($config[$key] as $value) {
                if (!is_string($value) || $value === '' || preg_match('/[\x00-\x20\x7f,]/', $value)) { throw new InvalidArgumentException('Invalid CORS value.'); }
            }
        }
        $config['methods'] = array_map('strtoupper', $config['methods']);
        if (!is_bool($config['credentials']) || !is_int($config['max_age']) || $config['max_age'] < 0) { throw new InvalidArgumentException('Invalid CORS configuration.'); }
        if ($config['credentials'] && in_array('*', $config['origins'], true)) { throw new InvalidArgumentException('Wildcard CORS origin cannot use credentials.'); }
        self::$cors = $config;
    }

    private static function corsResponse(): ?Response
    {
        if (self::$cors === null || ($origin = Request::header('Origin')) === null) { return null; }
        $c = self::$cors;
        header('Vary: Origin', false);
        $preflight = Request::method() === 'OPTIONS' && Request::header('Access-Control-Request-Method') !== null;
        if (!in_array($origin, $c['origins'], true) && !in_array('*', $c['origins'], true)) {
            return $preflight ? Response::text('CORS origin denied', 403) : null;
        }
        if (preg_match('/[\x00-\x1f\x7f]/', $origin)) { return Response::text('Invalid Origin', 400); }
        header('Access-Control-Allow-Origin: ' . (in_array('*', $c['origins'], true) ? '*' : $origin));
        if ($c['credentials']) { header('Access-Control-Allow-Credentials: true'); }
        if (!$preflight) { return null; }
        $method = strtoupper(Request::header('Access-Control-Request-Method') ?? '');
        $requested = array_filter(array_map('trim', explode(',', strtolower(Request::header('Access-Control-Request-Headers', '') ?? ''))));
        if (!in_array($method, $c['methods'], true) || array_diff($requested, array_map('strtolower', $c['headers']))) { return Response::text('CORS preflight denied', 403); }
        header('Access-Control-Allow-Methods: ' . implode(', ', $c['methods']));
        header('Access-Control-Allow-Headers: ' . implode(', ', $c['headers']));
        header('Access-Control-Max-Age: ' . max(0, (int) $c['max_age']));
        header('Vary: Access-Control-Request-Method, Access-Control-Request-Headers', false);
        return Response::noContent();
    }

    private static function error(int $status, string $message, array $headers = []): Response
    {
        if (str_contains(strtolower(Request::header('Accept', '') ?? ''), 'json') || Request::isJson()) {
            return Response::json(['message' => $message], $status, $headers);
        }
        foreach (['errors.' . $status, 'error' . $status] as $view) {
            if (View::exists($view)) { return Response::html(View::render($view), $status, $headers); }
        }
        return Response::text($message, $status, $headers);
    }

    private static function dispatch(): mixed
    {
        if (($cors = self::corsResponse()) !== null) { return $cors; }
        $method = Request::method();
        $path = Request::path();
        if (self::$basePath !== '' && $path !== self::$basePath && !str_starts_with($path, self::$basePath . '/')) { return self::error(404, '404 Not Found'); }
        $path = trim(substr($path, strlen(self::$basePath)), '/');
        $parts = array_map('rawurldecode', explode('/', $path));
        foreach ($parts as $part) {
            if (str_contains($part, '/') || str_contains($part, "\0")) { return self::error(400, '400 Bad Request'); }
        }
        $path = implode('/', $parts);
        $match = self::matches($method, $path) ?? ($method === 'HEAD' ? self::matches('GET', $path) : null);
        if ($match === null) {
            $allowed = [];
            foreach (array_keys(self::$routes) as $candidate) {
                if (self::matches($candidate, $path) !== null) { $allowed[] = $candidate; }
            }
            if (!$allowed) { return self::error(404, '404 Not Found'); }
            if (in_array('GET', $allowed, true)) { $allowed[] = 'HEAD'; }
            $allowed[] = 'OPTIONS';
            $headers = ['Allow' => implode(', ', array_unique($allowed))];
            return $method === 'OPTIONS' ? Response::noContent($headers) : self::error(405, '405 Method Not Allowed', $headers);
        }
        [$entry, $params] = $match;
        $middleware = self::$globalMiddleware;
        foreach ($entry['groups'] as $id) { $middleware = array_merge($middleware, self::$groups[$id]['middleware']); }
        foreach (array_merge($middleware, $entry['middleware']) as $handler) {
            if (is_string($handler)) { $handler = self::$namedMiddleware[$handler] ?? throw new RuntimeException('Unknown middleware: ' . $handler); }
            $result = $handler();
            if ($result === false) { return self::error(403, '403 Forbidden'); }
            if ($result !== null && $result !== true) { return $result; }
        }
        $callback = $entry['callback'];
        if (!is_callable($callback)) { $callback = [new $callback[0](), $callback[1]]; }
        return $callback(...$params);
    }

    public static function run(): void
    {
        $level = ob_get_level();
        ob_start();
        try {
            $result = self::dispatch();
            while (ob_get_level() > $level + 1) { if (!ob_end_flush()) { throw new RuntimeException('Cannot close output buffer.'); } }
            if (ob_get_level() !== $level + 1) { throw new RuntimeException('Controller closed dispatch buffer.'); }
            $echoed = (string) ob_get_clean();
            if ($result instanceof Response) { $result->send(Request::method() === 'HEAD'); return; }
            $status = http_response_code() ?: 200;
            if (is_array($result) || is_object($result)) { Response::json($result, $status)->send(Request::method() === 'HEAD'); }
            elseif (Request::method() !== 'HEAD' && !in_array($status, [204,205,304], true)) { echo $echoed . (string) ($result ?? ''); }
        } catch (Throwable $e) {
            while (ob_get_level() > $level) { if (!ob_end_clean()) { break; } }
            $status = $e instanceof \UnexpectedValueException && $e->getCode() === 400 ? 400 : 500;
            if ($status === 500) { error_log($e::class . ': ' . $e->getMessage()); }
            try {
                $result = self::$errorHandler !== null ? (self::$errorHandler)($e) : null;
                if (!$result instanceof Response) { $result = self::error($status, self::$debug ? $e->getMessage() : ($status === 400 ? '400 Invalid JSON' : '500 Internal Server Error')); }
            } catch (Throwable) { $result = Response::text('500 Internal Server Error', 500); }
            $result->send(Request::method() === 'HEAD');
        }
    }
}
