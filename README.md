# Dasintranet Framework 2.0.0

**Español** · [English](README.en.md)

Microframework PHP nativo para aplicaciones web y APIs REST. SQL directo mediante PDO, vistas PHP sin compilación, enrutamiento y clientes HTTP. Sin dependencias PHP externas, sin estructura MVC obligatoria y sin `.env` obligatorio.

## Índice

- [Requisitos e instalación](#requisitos-e-instalación)
- [Primer proyecto](#primer-proyecto)
- [Directorios y configuración](#directorios-y-configuración)
- [Rutas y middleware](#rutas-y-middleware)
- [Request y Response](#request-y-response)
- [Vistas](#vistas)
- [Base de datos](#base-de-datos)
- [API REST, autenticación y seguridad](#api-rest-autenticación-y-seguridad)
- [Clientes HTTP](#clientes-http)
- [Pruebas y publicación](#pruebas-y-publicación)
- [Migración y licencia](#migración-y-licencia)

## Requisitos e instalación

PHP 8.4 o posterior dentro de la serie 8.x, Composer 2. PDO y `pdo_mysql` solo para DB; `curl` solo para clientes HTTP. PHP incluye JSON. Se recomienda PHP-FPM con Nginx en producción; el servidor integrado es solo para desarrollo. El diseño utiliza estado estático por petición PHP convencional; no está diseñado para workers persistentes que atiendan simultáneamente varias peticiones (Swoole, RoadRunner, etc.).

Paquete: `dasintranet/framework`, namespace `Dasintranet\Framework`, autoload PSR-4.

Instala la versión 2.0.0 publicada en Packagist:

```bash
composer require dasintranet/framework:^2.0
```

Para desarrollar con el framework local (sin publicar todavía), organiza dos carpetas hermanas `framework/` (este paquete) y `miapp/`. En `miapp/composer.json`:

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

Si el repositorio del paquete no está en Packagist, se puede declarar como repositorio Composer de tipo `vcs` con su URL Git real. El `composer.json` del paquete debe estar en la raíz del repositorio/tag. Si el framework se encuentra dentro de otro repositorio, publica el paquete por separado o usa una estrategia de distribución compatible.

## Primer proyecto

Ejemplo web + API, sin base de datos. Incluido también en `examples/starter/` como proyecto de referencia; para probarlo desde esa carpeta ajusta la ruta de Composer al directorio del framework (`../..` en el ejemplo incluido).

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

Ejecutar desde `miapp/`:

```bash
php -S 127.0.0.1:8080 -t public public/index.php
curl http://127.0.0.1:8080/api/hello/Ana
```

Visita `http://127.0.0.1:8080/`. El servidor integrado con este router envía todas las peticiones a `index.php`; para servir archivos estáticos usa un router de desarrollo que devuelva `false` para archivos públicos reales o configura Nginx. Ejemplo orientativo de Nginx (adapta rutas y socket a tu servidor):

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

En producción configura HTTPS, permisos mínimos, `display_errors=Off` y logs privados. No expongas `vendor`, configuración ni secretos en el directorio público.

## Directorios y configuración

El framework no exige un `.env`, `config.php`, `app/`, `models/` ni un sistema de configuración central. Elige la estructura de tu proyecto. Composer resuelve controladores y otras clases según tu mapeo PSR-4. `Controller` es una clase base vacía, completamente opcional.

`Loader::boot(string|array $configuration)` registra vistas, helpers y rutas sin despachar; `Loader::run(...)` hace lo mismo y llama a `App::run()`. Con un directorio de aplicación utiliza `views/`, `controllers/functions.php` si existe y `routes/*.php` en orden alfabético. Con un array los paths son explícitos y opcionales. Se cargan una vez por petición (`require_once`).

```php
use Dasintranet\Framework\Loader;

Loader::run([
    'views' => __DIR__ . '/pantallas',
    'functions' => [__DIR__ . '/helpers.php'],
    'routes' => [__DIR__ . '/rutas/web.php', __DIR__ . '/rutas/api.php'],
]);
```

Sin Loader:

```php
use Dasintranet\Framework\App;
use Dasintranet\Framework\View;

View::setPath(__DIR__ . '/plantillas');
App::get('/', static fn () => View::render('inicio'));
App::run();
```

Solo DB o solo View no requieren `App::run()`. Cada componente se configura por separado. Puedes usar constantes heredadas para DB, arrays PHP o variables de entorno reales (`getenv`). Docker Compose puede cargar su propio `.env`; el framework no lo interpreta. No almacenes secretos en Git ni en el webroot.

## Rutas y middleware

```php
use Dasintranet\Framework\App;
use Dasintranet\Framework\Response;

App::get('/alumnos/nuevo', static fn () => 'Nuevo');
App::get('/alumnos/{id}', static fn (string $id) => ['id' => $id])
    ->where('id', '[0-9]+')->name('alumnos.show');
App::post('/alumnos', static fn () => Response::noContent());
$url = App::url('alumnos.show', ['id' => 42]);
```

Métodos de registro: `get`, `post`, `put`, `patch`, `delete`, `head`, `options` (todos reciben URI y callback, retornan manejador fluido). Los callbacks pueden ser closures, funciones o `[Clase::class, 'metodo']` (estático o instancia con constructor sin argumentos). Los parámetros de ruta llegan como strings en orden de aparición. Rutas estáticas tienen prioridad dentro de cada método; las dinámicas se evalúan en orden de registro. Duplicados exactos del mismo método/path y nombres repetidos se rechazan. Usa restricciones para evitar ambigüedad entre patrones dinámicos. `where()` recibe una expresión regular sin delimitadores `~` (no debe proceder de entrada de usuario). `name()` asigna nombre único. `url()` valida, codifica parámetros y genera URL relativa con base path; no construye query strings.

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

Los grupos pueden anidarse. Orden: middleware global, grupos externos a internos y ruta. Cada middleware sin argumentos devuelve `null` o `true` para continuar, `false` para 403 o una respuesta para detener el despacho. También puedes pasar un callback directamente a `->middleware(...)` o varios nombres. No es una cadena PSR-15 ni ejecuta lógica posterior al controlador.

`App::run()` ejecuta y envía la respuesta. Arrays/objetos se convierten automáticamente a JSON; strings/escalares y `echo` legado generan salida (no mezclar `echo` con `Response` o JSON). `Response` es preferible para controlar cabeceras/estado. HEAD explícito o fallback GET sin cuerpo, OPTIONS automático para rutas existentes, 404 si no existe ruta, 405 con `Allow` si no admite el método. CORS preflight puede responder antes del router. No simules PUT con `_method`; usa el método real.

```php
App::debug(false); // predeterminado
App::errorHandler(static function (Throwable $e) {
    return Response::text('Error interno', 500);
});
```

El handler recibe la excepción y debe devolver un `Response` (otro retorno usa el tratamiento predeterminado). JSON de entrada inválido produce 400 si llega al router; excepciones de aplicación producen 500. Los mensajes internos no se devuelven salvo debug; el log puede contener detalles sensibles, protégelo. Para errores automáticos se busca `errors.404`, `error404`, etc., salvo si el cliente solicita JSON con `Accept` o envía JSON. Si no existen vistas de error se devuelve texto genérico. El framework no atrapa errores fatales anteriores a la ejecución ni todos los errores de servidor.

## Request y Response

```php
use Dasintranet\Framework\Request;
use Dasintranet\Framework\Response;

$id = Request::get('id', 0);
$name = Request::post('nombre');
$authorization = Request::bearerToken();
$apiKey = Request::header('X-API-Key');
return Response::json(['ok' => true], 201);
```

| Request (estático) | Resultado |
|---|---|
| `method()`, `uri()`, `path()` | Método, URI original, path sin query |
| `get($key=null,$default=null)`, `post(...)` | Array completo o valor |
| `input($key=null,$default=null)` | GET/HEAD: query; JSON: cuerpo decodificado; POST: formulario; PUT/PATCH/etc. urlencoded: parseo del cuerpo |
| `body()` | Cuerpo crudo almacenado una vez |
| `json($assoc=true)` | JSON decodificado; excepción para JSON inválido |
| `header($name,$default=null)` | Cabecera o valor por defecto |
| `bearerToken()` | Token sintácticamente válido o null; no autentica |
| `isJson()`, `isAjax()` | Tipo JSON / cabecera X-Requested-With |
| `file($key=null)` | Datos de `$_FILES` (normalmente multipart POST) |
| `ip()` | `REMOTE_ADDR`, sin confiar en cabeceras proxy |

Los datos de entrada no están validados automáticamente. JSON puede ser un valor escalar; valida que sea objeto/array cuando corresponda. Para multipart en métodos distintos de POST, gestiona `request_parse_body()` explícitamente en PHP 8.4 antes de leer el cuerpo. Valida tamaño, extensión, MIME y destino de archivos; usa `move_uploaded_file`. Nunca conviertas un nombre aportado por el usuario directamente en ruta de archivo.

| Response (fábricas estáticas) | Firma |
|---|---|
| JSON | `json($data,$status=200,$headers=[])` |
| HTML | `html($body,$status=200,$headers=[])` |
| Texto | `text($body,$status=200,$headers=[])` |
| Redirección | `redirect($url,$status=302)` |
| Sin contenido | `noContent($headers=[])` |
| Archivo | `file($path,$type='application/octet-stream')` |
| Descarga | `download($path,$name=null,$type='application/octet-stream')` |

Las cabeceras adicionales son arrays asociativos nombre => valor. Cada fábrica retorna un objeto Response con `status`, `headers`, `body`; `send($head=false)` lo envía (App lo hace automáticamente, no llamar dos veces). 204/205/304 y HEAD no emiten cuerpo. Usa rutas de archivo controladas y redirecciones a destinos permitidos; no pases URLs arbitrarias del usuario. No implementa rangos HTTP ni streaming de respuestas JSON.

## Vistas

PHP nativo. `View::setPath($path)` define raíz, `getPath()` la consulta; `App::setViews()` y `getViews()` son aliases de compatibilidad. `render($name,$data=[])` retorna HTML; `partial(...)` equivale a render. Nombre sin `.php`: `alumnos.index` o `alumnos/index`. Se restringen archivos a la raíz configurada, incluyendo comprobación de enlaces simbólicos con `realpath`.

```php
use Dasintranet\Framework\View;

View::setPath(__DIR__ . '/views');
View::addPath('alumnos', __DIR__ . '/modules/alumnos/views');
View::share(['appName' => 'Mi aplicación']);
View::setLayout('app');
$html = View::extend('alumnos::index', ['title' => 'Alumnos'], 'admin');
```

`extend($name,$data=[],$layout=null)` usa `layouts/app.php` por defecto o `layouts/admin.php` si se elige `admin`. Layout de módulo: `alumnos::admin` busca `layouts/admin.php` en su raíz registrada. Los layouts reciben los datos y `$content` (HTML ya renderizado; no escapar esa variable). Si no existe `layouts/app.php`, el layout `app` conserva compatibilidad con `layouts/appHead.php` y `layouts/appFooter.php` si existen ambos. `share($data)` acumula datos; valores de la vista tienen prioridad. `exists($name)` comprueba si la vista existe. No hay secciones, compilación ni caché automática. No cierres el búfer de salida del framework dentro de una plantilla.

```php
<?php use Dasintranet\Framework\View; ?>
<?= View::partial('partials.menu', ['active' => 'home']) ?>
<h1><?= View::escape($title) ?></h1>
<script>const datos = <?= View::json($data) ?>;</script>
```

`escape($value)` aplica `htmlspecialchars` con UTF-8 y comillas; utiliza valores escalares/stringable. `json($value)` codifica JSON para una expresión JS dentro de un bloque `script` con flags HEX; no sustituye al escape de atributos HTML o URLs. El HTML de entrada no confiable siempre debe escaparse según contexto. Las plantillas son código PHP confiable, no un sandbox de seguridad. No hagas render de nombres de vista arbitrarios recibidos del cliente.

## Base de datos

Clase única estática `Db` (también `use Dasintranet\Framework\Db as DB;`). No instanciar. Una conexión PDO por petición, diferida hasta primera operación. No inicia sesión, ni carga vistas ni archivos de configuración.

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

Configura explícitamente las variables de entorno. `getenv` devuelve false si no existe: se rechaza para contraseñas. Alternativamente, define `DatabaseServer`, `Database`, `DatabaseUser`, `DatabasePassword` antes de usar DB. `configure()` reemplaza configuración (opciones omitidas vuelven a defaults/constantes), no abre conexión, libera la referencia anterior y rechaza el cambio durante transacción activa.

| Opción | Default |
|---|---|
| `host`, `port` | localhost (o constante), 3306 |
| `database`, `username`, `password` | constantes heredadas o null |
| `charset` | utf8mb4 |
| `collation`, `socket`, `ssl_ca` | null; socket Unix reemplaza host/port, CA habilita verificación de certificado |
| `sql_mode` | TRADITIONAL; null conserva configuración del servidor |
| `timeout` | 5 segundos (según controlador, no timeout SQL total) |
| `emulate_prepares` | false (true admite parámetro nominal repetido, útil en Preceptoria) |
| `persistent` | false; si true, PDO puede reutilizar conexión física entre peticiones, no recomendado sin revisar estado de sesión/aislamiento |

`connection()` entrega PDO; `disconnect()` libera la referencia del framework, siempre que no haya transacción (otras referencias o statements pueden mantener conexión viva). `inTransaction()` no abre conexión si no existe. No se administra un pool ni conexiones simultáneas múltiples. En proyectos multiinstituto, resuelve el host con una lista permitida y selecciona DB antes de primera consulta; nunca derives el nombre de DB de un host sin validar. En PHP-FPM el estado dura la petición. Si usas `ssl_ca`, instala la CA correcta y prueba la identidad del servidor en tu entorno.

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

| Método | Retorno / efecto |
|---|---|
| `select($sql,$params=[],$mode=PDO::FETCH_OBJ)` | array; permite FETCH_ASSOC, FETCH_COLUMN, etc. |
| `first($sql,$params=[])` | objeto o false |
| `value($sql,$params=[])` | valor primera columna o false |
| `find($table,$id)` / `find($table,$column,$value)` | objeto o false; identificadores validados |
| `insert`, `update`, `delete` (`$sql,$params=[]`) | int filas afectadas (no ID) |
| `query($strinsql,$parameters=null)` | array si hay columnas, int si no (compatibilidad) |
| `lastInsertId($name=null)` | string o false, directamente PDO; leer inmediatamente tras INSERT y antes de commit |
| `prepare($sql)` | PDOStatement sin ejecutar |
| `cursor($sql,$params=[])` | PDOStatement ejecutado; cerrar manualmente |
| `configure($config)`, `disconnect()` | void |
| `connection()` | PDO |
| `beginTransaction()`, `commit()`, `rollBack()`, `inTransaction()` | bool |
| `transaction($operation)` | retorno del callback; commit o rollback automático ante excepción |

Usa placeholders para datos; nombres de tablas/columnas no son parámetros, seleccionarlos desde listas permitidas. Las consultas nativas no permiten repetir el mismo placeholder nominal; usa nombres diferentes o emulación activada explícitamente. `select` y los helpers cierran su cursor automáticamente. Con `cursor` o `prepare` eres responsable de cerrarlo. PDO MySQL suele usar resultados almacenados en buffer; cursor evita crear todo el array de objetos pero no garantiza streaming no buffered.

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

Transacciones:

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

No se permiten transacciones anidadas. No hagas `commit`, `rollback` ni DDL con commit implícito dentro del callback automático. Usa tablas transaccionales (InnoDB), no mantengas transacciones abiertas durante llamadas de red. PDO propaga errores mediante excepciones.

## API REST, autenticación y seguridad

Ejemplo CRUD (requiere una DB configurada y autenticación según tu caso):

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

Este CRUD es un ejemplo de desarrollo; no publiques endpoints de escritura sin autorización. Valida reglas de negocio, permisos por registro, límites de tamaño y concurrencia. Códigos HTTP son independientes del formato de respuesta; no hay esquema JSON obligatorio. Prueba POST con `curl -H 'Content-Type: application/json' -H 'Accept: application/json' -d '{"nombre":"Ana"}' http://127.0.0.1:8080/api/v1/alumnos`.

### Sesiones y CSRF

Para aplicaciones web de mismo origen, normalmente bastan sesiones PHP. Inicia sesión solo donde se necesite; configura cookie Secure (HTTPS), HttpOnly, SameSite y `session.use_strict_mode`, regenera ID después de autenticar. El framework no administra usuarios.

```php
use Dasintranet\Framework\{App, Csrf, Request, Response};
App::middleware('csrf', static function () {
    if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
    return Csrf::validate(Request::post('_token')) ? true : Response::text('CSRF inválido', 403);
});
```

Formulario con sesión previamente iniciada:

```php
<input type="hidden" name="_token" value="<?= \Dasintranet\Framework\View::escape(\Dasintranet\Framework\Csrf::token()) ?>">
```

`Csrf::token()` genera y guarda token en sesión activa; `validate($token)` devuelve bool y no inicia sesión; `rotate()` reemplaza token tras cambios de autenticación. Aplica middleware a operaciones con efecto (POST/PUT/PATCH/DELETE), no solo a algunas rutas. Si usas AJAX con JSON, pasa token en una cabecera y valida esa cabecera. CSRF no sustituye autorización ni protección XSS.

### Tokens opacos para API

`Token::generate()` devuelve 64 caracteres hexadecimales aleatorios; `hash($token)` calcula SHA-256; `verify($token,$hash)` compara de forma segura. No genera ni valida JWT y no gestiona almacenamiento/caducidad automáticamente. Ejemplo de tabla opcional:

```sql
CREATE TABLE api_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL
) ENGINE=InnoDB;
```

Después de autenticar y autorizar al usuario, emitir por HTTPS:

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

Agrupa rutas y aplica `->middleware('token')`. Caducidad, rotación, revocación (`UPDATE api_tokens SET revoked_at=NOW() ...`), permisos y rate limiting son responsabilidades de la aplicación. Nunca almacenes ni registres tokens originales. Para JWT usa biblioteca mantenida mediante Composer con validación de firma, algoritmo, emisor, audiencia y expiración. No hay OAuth/JWT propio.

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

Opcional, global. Preflight `OPTIONS` valida origen, método y cabeceras solicitadas contra la política. Orígenes exactos (esquema, host y puerto), o `*` sin credenciales. CORS limita acceso de navegadores; no autentica ni impide peticiones directas, ni sustituye CSRF. Con cookies, usa lista exacta y `credentials=true` solo si realmente es necesario. Si un proxy ya administra CORS evita duplicar cabeceras.

## Clientes HTTP

`Api` y `ApiFree` son clases de instancia (varios clientes independientes). `HttpClient` es un único motor interno cURL; no necesitas usarlo directamente. `Api` admite Bearer y `getAccess()` Basic (GET, según contrato histórico); `ApiFree` admite peticiones sin token y sesión PHP compartida. HTTPS obligatorio para credenciales reconocidas; verificación TLS activada; redirecciones no seguidas automáticamente. No uses URLs de entrada sin lista de destinos permitidos (riesgo SSRF). No hagas llamadas a destinos de confianza con parámetros de URL arbitrarios; valida también DNS/red según despliegue.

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

`new Api($url=null,$method=null,$body=null,$token=null)` ejecuta si se da URL; `exec` mismos parámetros. `getAccess($url,$client_id,$client_secret)` hace GET con Basic. Para cambiar origen con un Bearer existente, pasa explícitamente el token nuevo en cuarto argumento o crea otro cliente. Un token vacío explícito elimina autenticación. No pongas Authorization/Cookie/API-Key en cabeceras personalizadas de Api; para API Keys puedes usar ApiFree con cabecera explícita HTTPS y cliente separado por origen.

```php
use Dasintranet\Framework\ApiFree;
$client = new ApiFree();
$client->shareSession = false;
$client->bodyEncoding = 'json';
$client->exec('https://api.example.com/items', 'POST', ['id'=>1]);
```

`new ApiFree($url=null,$method=null,$body=null)` y `exec` con los mismos parámetros; si el constructor recibe URL ejecuta inmediatamente, por eso configura primero creando sin URL. `shareSession=true` (default) comparte sesión activa solo por HTTPS con mismo `SERVER_NAME` y `SERVER_PORT` o destinos explícitamente confiables en `sessionHosts`. Usa `sessionHosts=['https://intranet.example:443']`; nombres sin esquema implican HTTPS y puerto 443. Configura servidor/proxy de modo confiable; no compartas sesión con otros tenants no autorizados. Requiere mismo backend de sesiones, libera el bloqueo durante la llamada y reabre al terminar. Las cookies son credenciales: desactiva en clientes externos.

`forwardResponse=false` por defecto; `true` reenvía código HTTP y un conjunto limitado de cabeceras (content-type, cache-control, expires, etag, last-modified, vary, location), no Set-Cookie ni cuerpo. Actívalo solo si el endpoint externo es confiable y realmente actúas como intermediario. Si usas `Response` explícita, esta controla el estado final. No envíes cabeceras antes de la llamada.

| Propiedad común | Comportamiento |
|---|---|
| `url`, `method`, `body` | Datos de solicitud retenidos; `exec` sin argumentos reutiliza; tercer argumento null explícito limpia body; GET/HEAD no lo envían |
| `bodyEncoding` | `json` (default Api), `legacy` (default ApiFree), `form` |
| `headers` | Lista de strings `Nombre: valor`, sustituyen defaults por nombre |
| `connectTimeout`, `timeout` | 5 y 30 segundos, enteros positivos |
| `caFile` | null o CA alternativa |
| `maxResponseBytes` | null o límite positivo de bytes durante recepción |
| `responseMode` | auto: objetos/arrays JSON o texto crudo; json: cualquier JSON válido o excepción; raw: texto original |
| `status` | Estado HTTP, 0 antes de una llamada o ante error |
| `response`, `rawBody` | Resultado decodificado y cuerpo sin alterar |
| `responseHeaders` | Array de nombres en minúsculas a listas de valores |
| `duration` | Segundos de petición |

Modo `json` convierte arrays/objetos a JSON, strings se envían tal cual. `form` convierte arrays a URL encoded. `legacy` pasa arrays a cURL multipart (incluye `CURLFile`); se retira Content-Type manual para que cURL genere boundary. Configura Content-Type adecuado para otros strings. No se envía body para GET/HEAD. HTTP 4xx/5xx son respuestas normales; fallos de transporte/validación/JSON estricto lanzan excepción. No reutilices clientes con cabeceras secretas para distintos servidores. No hay retries automáticos.

```php
$client->responseMode = 'raw';
$client->maxResponseBytes = 2_000_000;
$client->exec('https://api.example.com/report', 'GET', null);
```

## Pruebas y publicación

```bash
php tests/run.php
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
```

Pruebas de DB simulado, vistas/router/Request/Response/Token/CSRF y clientes cURL simulados. Las de integración DB necesitan una base de pruebas y permiso para crear tablas temporales; no apuntes a producción:

```bash
export DB_HOST=127.0.0.1 DB_DATABASE=framework_test DB_USERNAME=framework_test
# Define DB_PASSWORD mediante un mecanismo seguro.
php tests/db_integration.php
```

HTTP real, en dos terminales:

```bash
php -S 127.0.0.1:8765 tests/fixtures/http.php
```

```bash
TEST_HTTP_URL=http://127.0.0.1:8765/ php tests/http_integration.php
```

Workflow `.github/workflows/tests.yml` para PHP 8.4/8.5 y MariaDB 11.4, con prueba HTTP local. Si el paquete está dentro de un monorepo, adapta la ubicación del workflow y `working-directory`. No se ha ejecutado en GitHub desde esta entrega.

Para publicar futuras versiones de código, verifica los tests, revisa `git diff`, crea un commit y una nueva etiqueta de versión en el repositorio del paquete. No es necesario mover la etiqueta `v2.0.0` para actualizar únicamente la documentación. No fijes el campo `version` en composer.json; Composer obtiene versión de tags. Tras publicar, las aplicaciones deben actualizar su restricción a `^2.0`, adaptar el código y ejecutar `composer update dasintranet/framework`.

## Migración y licencia

Consulta [CHANGELOG.md](CHANGELOG.md) y [UPGRADE.md](UPGRADE.md). La versión 2.0.0 rompe compatibilidad con `new Db()`, `new View()`, callback de `transaction` con instancia y algunos comportamientos de clientes HTTP. No despliegues sobre una aplicación 1.x sin adaptarla. No modifica Preceptoria directamente. Autoload PSR-4, licencia MIT y nombre del paquete conservados. No implementa PSR-7/15/17, ORM, DI, JWT propio, autenticación completa, colas ni caché.
