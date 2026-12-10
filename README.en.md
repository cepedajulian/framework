# Dasintranet Framework 2.0.0

[Español](README.md) · **English**

Native PHP microframework for web applications and REST APIs. Direct SQL through PDO, native PHP views without compilation, routing and HTTP clients. No external PHP dependencies, mandatory MVC structure or mandatory `.env` file.

## Contents

- [Requirements and installation](#requirements-and-installation)
- [First project](#first-project)
- [Directories and configuration](#directories-and-configuration)
- [Routes and middleware](#routes-and-middleware)
- [Request and Response](#request-and-response)
- [Views](#views)
- [Database](#database)
- [REST API, authentication and security](#rest-api-authentication-and-security)
- [HTTP clients](#http-clients)
- [Testing and publishing](#testing-and-publishing)
- [Migration and license](#migration-and-license)

## Requirements and installation

PHP 8.4 or later within the 8.x series, Composer 2. PDO and `pdo_mysql` are needed only for database access; `curl` only for HTTP clients. PHP includes JSON. PHP-FPM with Nginx is recommended in production; the built-in server is for development only. The design uses static state per conventional PHP request; it is not intended for persistent workers handling multiple requests concurrently (Swoole, RoadRunner, etc.).

Package: `dasintranet/framework`, namespace `Dasintranet\Framework`, PSR-4 autoloading.

Install the published 2.0.0 release from Packagist:

```bash
composer require dasintranet/framework:^2.0
```

To develop with a local copy of the framework, arrange two sibling directories, `framework/` (this package) and `miapp/`. In `miapp/composer.json`:

```json
{
    "name": "miapp/web",
    "type": "project",
    "require": {"php": "^8.4", "dasintranet/framework": "^2.0"},
    "repositories": [{"type": "path", "url": "../framework", "options": {"symlink": true, "versions": {"dasintranet/framework": "2.0.0"}}}],
    "autoload": {"psr-4": {"App\\Controllers\\": "app/controllers/"}}
}
```

```bash
composer install
```

If the package repository is not available on Packagist, declare a Composer repository of type `vcs` with its actual Git URL. The package's `composer.json` must be at the repository/tag root. If the framework resides within another repository, publish the package separately or use a compatible distribution strategy.

## First project

Web + API example, without a database. Also included in `examples/starter/` as a reference project; to run it from that directory, adjust the Composer path to the framework directory (`../..` in the included example).

```text
miapp/
├── app/
│   ├── controllers/HomeController.php
│   ├── routes/web.php
│   └── views/
│       ├── home.php
│       └── layouts/app.php
├── public/index.php
├── composer.json
└── vendor/             # generado por Composer
```

`public/index.php`:

```php
<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Dasintranet\Framework\Loader;

Loader::run(dirname(__DIR__) . '/app');
```

`app/routes/web.php`:

```php
<?php

use App\Controllers\HomeController;
use Dasintranet\Framework\App;
use Dasintranet\Framework\Response;

App::get('/', [HomeController::class, 'index'])->name('home');
App::get('/api/hello/{name}', static fn (string $name) => Response::json(['hello' => $name]));
```

`app/controllers/HomeController.php`:

```php
<?php

namespace App\Controllers;

use Dasintranet\Framework\View;

class HomeController
{
    public function index(): string
    {
        return View::extend('home', ['title' => 'Mi primera aplicación']);
    }
}
```

`app/views/home.php`:

```php
<h1><?= \Dasintranet\Framework\View::escape($title) ?></h1>
<p>Dasintranet está funcionando.</p>
```

`app/views/layouts/app.php`:

```php
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title><?= \Dasintranet\Framework\View::escape($title) ?></title>
</head>
<body><?= $content ?></body>
</html>
```

Run from `miapp/`:

```bash
php -S 127.0.0.1:8080 -t public public/index.php
curl http://127.0.0.1:8080/api/hello/Ana
```

Visit `http://127.0.0.1:8080/`. With this router, the built-in server sends all requests to `index.php`; to serve static files, use a development router that returns `false` for actual public files or configure Nginx. Sample Nginx configuration (adjust paths and socket to your server):

```nginx
server {
    listen 80;
    server_name ejemplo.com;
    root /var/www/miapp/public;
    index index.php;
    location / { try_files $uri $uri/ /index.php?$query_string; }
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }
    location ~ \.php$ { return 404; }
    location ~ /\. { deny all; }
}
```

In production, configure HTTPS, minimum permissions, `display_errors=Off` and private logs. Do not expose `vendor`, configuration or secrets in the public directory.

## Directories and configuration

The framework does not require `.env`, `config.php`, `app/`, `models/` or a centralized configuration system. Choose your own project structure. Composer resolves controllers and other classes according to your PSR-4 mapping. `Controller` is an empty, entirely optional base class.

`Loader::boot(string|array $configuration)` registers views, helpers and routes without dispatching; `Loader::run(...)` does the same and calls `App::run()`. Given an application directory, it uses `views/`, `controllers/functions.php` if present, and `routes/*.php` in alphabetical order. Given an array, paths are explicit and optional. Files are loaded once per request (`require_once`).

```php
use Dasintranet\Framework\Loader;

Loader::run([
    'views' => __DIR__ . '/pantallas',
    'functions' => [__DIR__ . '/helpers.php'],
    'routes' => [__DIR__ . '/rutas/web.php', __DIR__ . '/rutas/api.php'],
]);
```

Without Loader:

```php
use Dasintranet\Framework\App;
use Dasintranet\Framework\View;

View::setPath(__DIR__ . '/plantillas');
App::get('/', static fn () => View::render('inicio'));
App::run();
```

Using only DB or View does not require `App::run()`. Each component is configured separately. You can use legacy constants for DB, PHP arrays or actual environment variables (`getenv`). Docker Compose can load its own `.env`; the framework does not parse it. Do not store secrets in Git or in the webroot.

## Routes and middleware

```php
use Dasintranet\Framework\App;
use Dasintranet\Framework\Response;

App::get('/alumnos/nuevo', static fn () => 'Nuevo');
App::get('/alumnos/{id}', static fn (string $id) => ['id' => $id])
    ->where('id', '[0-9]+')->name('alumnos.show');
App::post('/alumnos', static fn () => Response::noContent());
$url = App::url('alumnos.show', ['id' => 42]);
```

Registration methods: `get`, `post`, `put`, `patch`, `delete`, `head`, `options` (all accept a URI and callback and return a fluent handle). Callbacks may be closures, functions or `[Class::class, 'method']` (static or instance methods with an argument-free constructor). Route parameters arrive as strings in their order of appearance. Static routes have priority within each method; dynamic routes are evaluated in registration order. Exact duplicates of method/path and duplicate names are rejected. Use constraints to avoid ambiguity between dynamic patterns. `where()` accepts a regular expression without `~` delimiters (never sourced from user input). `name()` assigns a unique name. `url()` validates and encodes parameters and generates a relative URL including the base path; it does not construct query strings.

```php
App::setBasePath('/administracion');  // rutas relativas a ese prefijo
App::middleware(static function () {
    // Middleware global para rutas encontradas.
});
App::middleware('auth', static function () {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['user_id'])) {
        return Response::redirect('/login');
    }
    return true;
});
App::group('/admin', static function () {
    App::get('/usuarios', static fn () => 'Usuarios');
})->middleware('auth');
```

Groups can be nested. Execution order: global middleware, outer-to-inner groups, then route middleware. Each argument-free middleware returns `null` or `true` to continue, `false` for 403, or a response to stop dispatch. You can also pass a callback directly to `->middleware(...)` or multiple names. This is not a PSR-15 chain and does not execute logic after the controller.

`App::run()` executes and sends the response. Arrays/objects are automatically converted to JSON; strings/scalars and legacy `echo` generate output (do not mix `echo` with `Response` or JSON). Prefer `Response` to control headers and status. Explicit HEAD or GET fallback without a body, automatic OPTIONS for existing routes, 404 for nonexistent routes, 405 with `Allow` for unsupported methods. CORS preflight may respond before the router. Do not emulate PUT with `_method`; use the actual method.

```php
App::debug(false); // predeterminado
App::errorHandler(static function (Throwable $e) {
    return Response::text('Error interno', 500);
});
```

The handler receives the exception and must return a `Response` (other return values fall back to default handling). Invalid incoming JSON produces 400 if it reaches the router; application exceptions produce 500. Internal messages are not returned unless debug is enabled; logs may contain sensitive details, so protect them. Automatic errors look for `errors.404`, `error404`, etc., unless the client requests JSON via `Accept` or sends JSON. If no error view exists, generic text is returned. The framework does not catch fatal errors occurring before execution or all server errors.

## Request and Response

```php
use Dasintranet\Framework\Request;
use Dasintranet\Framework\Response;

$id = Request::get('id', 0);
$name = Request::post('nombre');
$authorization = Request::bearerToken();
$apiKey = Request::header('X-API-Key');
return Response::json(['ok' => true], 201);
```

| Request (static) | Result |
|---|---|
| `method()`, `uri()`, `path()` | Method, original URI, path without query |
| `get($key=null,$default=null)`, `post(...)` | Full array or value |
| `input($key=null,$default=null)` | GET/HEAD: query; JSON: decoded body; POST: form; PUT/PATCH/etc. urlencoded: parsed body |
| `body()` | Raw body cached once |
| `json($assoc=true)` | Decoded JSON; exception for invalid JSON |
| `header($name,$default=null)` | Header or default value |
| `bearerToken()` | Syntactically valid token or null; does not authenticate |
| `isJson()`, `isAjax()` | JSON content type / X-Requested-With header |
| `file($key=null)` | `$_FILES` data (usually multipart POST) |
| `ip()` | `REMOTE_ADDR`, without trusting proxy headers |

Input data is not automatically validated. JSON may be a scalar; validate that it is an object/array when appropriate. For multipart with methods other than POST, explicitly handle `request_parse_body()` in PHP 8.4 before reading the body. Validate file size, extension, MIME and destination; use `move_uploaded_file`. Never directly turn a user-supplied filename into a file path.

| Response (static factories) | Signature |
|---|---|
| JSON | `json($data,$status=200,$headers=[])` |
| HTML | `html($body,$status=200,$headers=[])` |
| Text | `text($body,$status=200,$headers=[])` |
| Redirect | `redirect($url,$status=302)` |
| No content | `noContent($headers=[])` |
| File | `file($path,$type='application/octet-stream')` |
| Download | `download($path,$name=null,$type='application/octet-stream')` |

Additional headers are associative arrays of name => value. Each factory returns a Response object with `status`, `headers`, `body`; `send($head=false)` sends it (App does this automatically; do not call it twice). 204/205/304 and HEAD emit no body. Use controlled file paths and redirects to allowed destinations; do not pass arbitrary user-supplied URLs. HTTP ranges and streaming JSON responses are not implemented.

## Views

Native PHP. `View::setPath($path)` sets the root, `getPath()` retrieves it; `App::setViews()` and `getViews()` are compatibility aliases. `render($name,$data=[])` returns HTML; `partial(...)` is equivalent to render. Names omit `.php`: `alumnos.index` or `alumnos/index`. Files are restricted to the configured root, including symbolic link checks using `realpath`.

```php
use Dasintranet\Framework\View;

View::setPath(__DIR__ . '/views');
View::addPath('alumnos', __DIR__ . '/modules/alumnos/views');
View::share(['appName' => 'Mi aplicación']);
View::setLayout('app');
$html = View::extend('alumnos::index', ['title' => 'Alumnos'], 'admin');
```

`extend($name,$data=[],$layout=null)` uses `layouts/app.php` by default, or `layouts/admin.php` when `admin` is selected. Module layout: `alumnos::admin` looks for `layouts/admin.php` in its registered root. Layouts receive the data and `$content` (already-rendered HTML; do not escape this variable). If `layouts/app.php` is absent, the `app` layout retains compatibility with `layouts/appHead.php` and `layouts/appFooter.php` when both exist. `share($data)` accumulates shared data; view-specific values take precedence. `exists($name)` checks whether a view exists. No sections, compilation or automatic caching. Do not close the framework's output buffer within a template.

```php
<?php use Dasintranet\Framework\View; ?>
<?= View::partial('partials.menu', ['active' => 'home']) ?>
<h1><?= View::escape($title) ?></h1>
<script>const datos = <?= View::json($data) ?>;</script>
```

`escape($value)` applies `htmlspecialchars` with UTF-8 and quote escaping; use scalar/stringable values. `json($value)` encodes JSON for a JS expression within a `script` block using HEX flags; it is not a substitute for escaping HTML attributes or URLs. Untrusted input must always be escaped according to its context. Templates are trusted PHP code, not a security sandbox. Do not render arbitrary view names received from the client.

## Database

Single static `Db` class (also `use Dasintranet\Framework\Db as DB;`). Do not instantiate it. One PDO connection per request, deferred until the first operation. It does not start sessions or load views or configuration files.

```php
use Dasintranet\Framework\Db;

Db::configure([
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => (int)(getenv('DB_PORT') ?: 3306),
    'database' => getenv('DB_DATABASE') ?: 'miapp',
    'username' => getenv('DB_USERNAME') ?: 'miapp',
    'password' => getenv('DB_PASSWORD'), // debe existir (string)
]);
```

Explicitly configure the environment variables. `getenv` returns false if absent: this is rejected for passwords. Alternatively, define `DatabaseServer`, `Database`, `DatabaseUser`, `DatabasePassword` before using DB. `configure()` replaces configuration (omitted options revert to defaults/constants), does not open a connection, releases the previous reference and rejects changes during an active transaction.

| Option | Default |
|---|---|
| `host`, `port` | localhost (or constant), 3306 |
| `database`, `username`, `password` | Legacy constants or null |
| `charset` | utf8mb4 |
| `collation`, `socket`, `ssl_ca` | null; Unix socket replaces host/port, CA enables certificate verification |
| `sql_mode` | TRADITIONAL; null preserves server configuration |
| `timeout` | 5 seconds (driver-dependent; not a total SQL timeout) |
| `emulate_prepares` | false (true supports repeated named parameters, useful in Preceptoria) |
| `persistent` | false; if true, PDO may reuse physical connections across requests, not recommended without reviewing session state/isolation |

`connection()` returns PDO; `disconnect()` releases the framework's reference provided no transaction is active (other references or statements can keep the connection alive). `inTransaction()` does not open a connection if none exists. No pool or multiple concurrent connections are managed. In multi-institution projects, resolve the host against an allowlist and select the database before the first query; never derive the database name from an unvalidated host. In PHP-FPM state lasts for the request. If using `ssl_ca`, install the correct CA and test server identity verification in your environment.

```php
$alumnos = Db::select('SELECT * FROM alumnos WHERE curso = ?', [3]);
$alumno = Db::first('SELECT * FROM alumnos WHERE id = :id', ['id' => 15]);
$total = Db::value('SELECT COUNT(*) FROM alumnos');
$ids = Db::select('SELECT id FROM alumnos', [], PDO::FETCH_COLUMN);
$alumno = Db::find('alumnos', 15);
$alumno = Db::find('alumnos', 'documento', '12345678');
Db::insert('INSERT INTO alumnos (nombre) VALUES (?)', ['Ana']);
$id = Db::lastInsertId();
Db::update('UPDATE alumnos SET nombre=? WHERE id=?', ['Eva', $id]);
Db::delete('DELETE FROM alumnos WHERE id=?', [$id]);
```

| Method | Return value / effect |
|---|---|
| `select($sql,$params=[],$mode=PDO::FETCH_OBJ)` | array; supports FETCH_ASSOC, FETCH_COLUMN, etc. |
| `first($sql,$params=[])` | object or false |
| `value($sql,$params=[])` | first column value or false |
| `find($table,$id)` / `find($table,$column,$value)` | object or false; validated identifiers |
| `insert`, `update`, `delete` (`$sql,$params=[]`) | int affected rows (not ID) |
| `query($strinsql,$parameters=null)` | array if there are columns, int otherwise (compatibility) |
| `lastInsertId($name=null)` | string or false, directly from PDO; read immediately after INSERT and before commit |
| `prepare($sql)` | Unexecuted PDOStatement |
| `cursor($sql,$params=[])` | Executed PDOStatement; close manually |
| `configure($config)`, `disconnect()` | void |
| `connection()` | PDO |
| `beginTransaction()`, `commit()`, `rollBack()`, `inTransaction()` | bool |
| `transaction($operation)` | Callback return value; automatic commit or rollback on exception |

Use placeholders for data; table/column names are not parameters, so choose them from allowlists. Native prepared statements do not allow reuse of the same named placeholder; use distinct names or explicitly enable emulation. `select` and the helpers close their cursors automatically. With `cursor` or `prepare` you are responsible for closing them. PDO MySQL typically buffers results; cursors avoid building a complete array of objects but do not guarantee unbuffered streaming.

```php
$stmt = Db::prepare('UPDATE alumnos SET nota=? WHERE id=?');
try {
    foreach ($notas as $nota) {
        $stmt->execute([$nota['nota'], $nota['id']]);
    }
} finally {
    $stmt->closeCursor();
}

$stmt = Db::cursor('SELECT * FROM alumnos');
try {
    while ($row = $stmt->fetch()) {
        // procesar fila
    }
} finally {
    $stmt->closeCursor();
}
```

Transactions:

```php
Db::transaction(static function () {
    Db::insert('INSERT INTO alumnos (nombre) VALUES (?)', ['Ana']);
    Db::update('UPDATE contadores SET total=total+1');
});

Db::beginTransaction();
try {
    Db::update('UPDATE contadores SET total=0');
    Db::commit();
} catch (Throwable $e) {
    if (Db::inTransaction()) {
        Db::rollBack();
    }
    throw $e;
}
```

Nested transactions are not allowed. Do not call `commit`, `rollback` or DDL with implicit commits inside the automatic callback. Use transactional tables (InnoDB), and do not keep transactions open during network calls. PDO propagates errors via exceptions.

## REST API, authentication and security

CRUD example (requires a configured database and authentication appropriate to your use case):

```sql
CREATE TABLE alumnos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

```php
use Dasintranet\Framework\{App, Db, Request, Response};

App::group('/api/v1', static function () {
    App::get('/alumnos', static fn () => Db::select('SELECT id,nombre FROM alumnos'));
    App::get('/alumnos/{id}', static function (string $id) {
        $row = Db::find('alumnos', $id);
        return $row === false ? Response::json(['message'=>'No encontrado'], 404) : Response::json($row);
    })->where('id', '[0-9]+');
    App::post('/alumnos', static function () {
        $data = Request::json();
        $nombre = is_array($data) ? ($data['nombre'] ?? null) : null;
        if (!is_string($nombre) || trim($nombre) === '' || strlen($nombre) > 150) {
            return Response::json(['message'=>'Nombre inválido'], 422);
        }
        Db::insert('INSERT INTO alumnos (nombre) VALUES (?)', [trim($nombre)]);
        return Response::json(['id'=>Db::lastInsertId()], 201);
    });
    App::put('/alumnos/{id}', static function (string $id) {
        $data = Request::json();
        $nombre = is_array($data) ? ($data['nombre'] ?? null) : null;
        if (!is_string($nombre) || trim($nombre) === '' || strlen($nombre) > 150) {
            return Response::json(['message'=>'Nombre inválido'], 422);
        }
        if (Db::find('alumnos', $id) === false) {
            return Response::json(['message'=>'No encontrado'], 404);
        }
        Db::update('UPDATE alumnos SET nombre=? WHERE id=?', [trim($nombre),$id]);
        return Response::noContent();
    })->where('id', '[0-9]+');
    App::delete('/alumnos/{id}', static function (string $id) {
        return Db::delete('DELETE FROM alumnos WHERE id=?', [$id]) ? Response::noContent() : Response::json(['message'=>'No encontrado'],404);
    })->where('id', '[0-9]+');
}); // En producción, añade ->middleware('auth') o el middleware de token.
```

This CRUD is a development example; do not publish write endpoints without authorization. Validate business rules, per-record permissions, size limits and concurrency. HTTP codes are independent of the response format; no JSON schema is mandatory. Test POST with `curl -H 'Content-Type: application/json' -H 'Accept: application/json' -d '{"nombre":"Ana"}' http://127.0.0.1:8080/api/v1/alumnos`.

### Sessions and CSRF

For same-origin web applications, PHP sessions are usually sufficient. Start sessions only where needed; configure Secure (HTTPS), HttpOnly and SameSite cookies and `session.use_strict_mode`, and regenerate the ID after authentication. The framework does not manage users.

```php
use Dasintranet\Framework\{App, Csrf, Request, Response};
App::middleware('csrf', static function () {
    if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
    return Csrf::validate(Request::post('_token')) ? true : Response::text('CSRF inválido', 403);
});
```

Form with an already-started session:

```php
<input type="hidden" name="_token" value="<?= \Dasintranet\Framework\View::escape(\Dasintranet\Framework\Csrf::token()) ?>">
```

`Csrf::token()` generates and stores a token in the active session; `validate($token)` returns bool and does not start a session; `rotate()` replaces the token after authentication changes. Apply middleware to state-changing operations (POST/PUT/PATCH/DELETE), not just some routes. If using AJAX with JSON, pass the token in a header and validate that header. CSRF does not replace authorization or XSS protection.

### Opaque API tokens

`Token::generate()` returns 64 random hexadecimal characters; `hash($token)` computes SHA-256; `verify($token,$hash)` compares securely. It neither generates nor validates JWTs and does not automatically manage storage/expiration. Optional table example:

```sql
CREATE TABLE api_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL
) ENGINE=InnoDB;
```

After authenticating and authorizing the user, issue the token over HTTPS:

```php
use Dasintranet\Framework\{Token, Db, Response};
$token = Token::generate();
Db::insert('INSERT INTO api_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))', [$userId, Token::hash($token)]);
return Response::json(['token' => $token, 'expires_in' => 3600], 201, ['Cache-Control'=>'no-store']);
```

Middleware:

```php
use Dasintranet\Framework\{App, Request, Response, Token, Db};
App::middleware('token', static function () {
    $token = Request::bearerToken();
    $access = $token === null ? false : Db::first('SELECT user_id FROM api_tokens WHERE token_hash=? AND expires_at>NOW() AND revoked_at IS NULL', [Token::hash($token)]);
    if (!$access) {
        return Response::json(['message'=>'Unauthorized'], 401, ['WWW-Authenticate'=>'Bearer']);
    }
    // Establecer identidad validada y comprobar permisos para la operación.
    return true;
});
```

Group routes and apply `->middleware('token')`. Expiration, rotation, revocation (`UPDATE api_tokens SET revoked_at=NOW() ...`), permissions and rate limiting are application responsibilities. Never store or log original tokens. For JWT, use a maintained Composer library with signature, algorithm, issuer, audience and expiration validation. There is no built-in OAuth/JWT implementation.

### CORS

```php
App::cors([
    'origins' => ['https://frontend.example'],
    'methods' => ['GET','POST','PUT','PATCH','DELETE'],
    'headers' => ['Content-Type','Authorization'],
    'credentials' => false,
    'max_age' => 600,
]);
```

Optional, global. Preflight `OPTIONS` validates the requested origin, method and headers against the policy. Exact origins (scheme, host and port), or `*` without credentials. CORS restricts browser access; it does not authenticate, prevent direct requests or replace CSRF. With cookies, use an exact allowlist and `credentials=true` only when genuinely needed. If a proxy already manages CORS, avoid duplicate headers.

## HTTP clients

`Api` and `ApiFree` are instance classes (multiple independent clients). `HttpClient` is a single internal cURL engine; you do not need to use it directly. `Api` supports Bearer and Basic through `getAccess()` (GET, as in the historical contract); `ApiFree` supports token-free requests and shared PHP sessions. HTTPS is required for recognized credentials; TLS verification is enabled; redirects are not followed automatically. Do not use input URLs without an allowlist of destinations (SSRF risk). Do not make calls to trusted destinations with arbitrary URL parameters; also validate DNS/network according to deployment.

```php
use Dasintranet\Framework\Api;
$api = new Api();
$api->token = $token;
$api->timeout = 15;
$api->connectTimeout = 5;
$api->headers = ['X-Request-ID: ejemplo'];
$result = $api->exec('https://api.example.com/alumnos', 'POST', ['nombre'=>'Ana']);
$status = $api->status;
```

`new Api($url=null,$method=null,$body=null,$token=null)` executes if a URL is provided; `exec` takes the same parameters. `getAccess($url,$client_id,$client_secret)` performs a GET with Basic authentication. To change origins with an existing Bearer token, explicitly pass the new token as the fourth argument or create a separate client. An explicitly empty token removes authentication. Do not put Authorization/Cookie/API-Key in custom Api headers; for API keys, use ApiFree with an explicit HTTPS header and a separate client per origin.

```php
use Dasintranet\Framework\ApiFree;
$client = new ApiFree();
$client->shareSession = false;
$client->bodyEncoding = 'json';
$client->exec('https://api.example.com/items', 'POST', ['id'=>1]);
```

`new ApiFree($url=null,$method=null,$body=null)` and `exec` take the same parameters; if the constructor receives a URL, it executes immediately, so configure it first by constructing without a URL. `shareSession=true` (default) shares the active session only over HTTPS with the same `SERVER_NAME` and `SERVER_PORT` or explicitly trusted destinations in `sessionHosts`. Use `sessionHosts=['https://intranet.example:443']`; names without a scheme imply HTTPS and port 443. Configure your server/proxy securely; do not share sessions with unauthorized tenants. Requires the same session backend, releases the lock during the call and reopens the session afterward. Cookies are credentials: disable sharing for external clients.

`forwardResponse=false` by default; `true` forwards the HTTP status and a limited set of headers (content-type, cache-control, expires, etag, last-modified, vary, location), not Set-Cookie or the body. Enable only when the external endpoint is trusted and you are actually acting as an intermediary. If you use an explicit `Response`, it controls the final status. Do not send headers before the call.

| Common property | Behavior |
|---|---|
| `url`, `method`, `body` | Retained request data; `exec` without arguments reuses it; explicit null as third argument clears body; GET/HEAD do not send it |
| `bodyEncoding` | `json` (default Api), `legacy` (default ApiFree), `form` |
| `headers` | List of `Name: value` strings, overriding defaults by name |
| `connectTimeout`, `timeout` | 5 and 30 seconds, positive integers |
| `caFile` | null or alternative CA |
| `maxResponseBytes` | null or positive byte limit during reception |
| `responseMode` | auto: JSON objects/arrays or raw text; json: any valid JSON or exception; raw: original text |
| `status` | HTTP status, 0 before a call or on error |
| `response`, `rawBody` | Decoded result and unmodified body |
| `responseHeaders` | Array of lowercase names mapped to lists of values |
| `duration` | Request duration in seconds |

`json` mode converts arrays/objects to JSON; strings are sent unchanged. `form` converts arrays to URL encoded data. `legacy` passes arrays to cURL multipart (including `CURLFile`); manual Content-Type is removed so cURL generates the boundary. Set the appropriate Content-Type for other strings. No body is sent for GET/HEAD. HTTP 4xx/5xx are normal responses; transport/validation/strict JSON failures throw exceptions. Do not reuse clients with secret headers across servers. There are no automatic retries.

```php
$client->responseMode = 'raw';
$client->maxResponseBytes = 2_000_000;
$client->exec('https://api.example.com/report', 'GET', null);
```

## Testing and publishing

```bash
php tests/run.php
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
```

Mock DB, views/router/Request/Response/Token/CSRF and simulated cURL client tests. DB integration tests require a test database and permission to create temporary tables; do not target production:

```bash
export DB_HOST=127.0.0.1 DB_DATABASE=framework_test DB_USERNAME=framework_test
# Define DB_PASSWORD mediante un mecanismo seguro.
php tests/db_integration.php
```

Real HTTP, in two terminals:

```bash
php -S 127.0.0.1:8765 tests/fixtures/http.php
```

```bash
TEST_HTTP_URL=http://127.0.0.1:8765/ php tests/http_integration.php
```

Workflow `.github/workflows/tests.yml` for PHP 8.4/8.5 and MariaDB 11.4, with a local HTTP test. If the package is within a monorepo, adjust the workflow location and `working-directory`. Remote CI execution was not verified as part of the original delivery.

For future code releases, verify tests, review `git diff`, create a commit and a new version tag in the package repository. Do not set the `version` field in composer.json; Composer derives versions from tags. After publishing, applications should update their constraints if necessary, adapt their code and run `composer update dasintranet/framework`. Documentation-only updates do not require moving the existing `v2.0.0` tag.

## Migration and license

See [CHANGELOG.en.md](CHANGELOG.en.md) and [UPGRADE.en.md](UPGRADE.en.md). Version 2.0.0 breaks compatibility with `new Db()`, `new View()`, the `transaction` callback receiving an instance, and some HTTP client behavior. Do not deploy over a 1.x application without adapting it. It does not modify Preceptoria directly. PSR-4 autoloading, MIT license and package name are retained. It does not implement PSR-7/15/17, ORM, DI, its own JWT, complete authentication, queues or caching.
