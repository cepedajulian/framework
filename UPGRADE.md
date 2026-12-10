# Migración de 1.0.2 a 2.0.0

**Español** · [English](UPGRADE.en.md)

1. Haz copia del repositorio y ejecuta las pruebas 1.x. Extrae el ZIP completo del framework sobre **la raíz del paquete** (donde está `composer.json`), no dentro de `src/` ni en `vendor/` de una aplicación. No elimina archivos.
2. Sustituye `new Db()` y todas las llamadas `$db->...` por `Db::...`. `db()` desaparece; usa `connection()` si necesitas PDO. `lastInsertId()` devuelve `string|false`, no int almacenado; léelo después de INSERT antes de commit. `transaction(function ($db) {...})` pasa a `transaction(function () {...})`; usa `Db::...` dentro. No se permiten transacciones anidadas. Las constantes tradicionales siguen funcionando.
3. Sustituye `(new View())->render/extend` por `View::render/extend`. Se pierde herencia `View extends App`; usa App para rutas. `layouts/app.php` tiene prioridad; si no existe, `appHead.php` y `appFooter.php` se conservan. Reserva `$content` para layout y variables internas con prefijo `__`. Escapa datos no confiables.
4. Loader admite las mismas llamadas string y nueva configuración array; ahora usa `require_once`. Registra rutas únicas por método/path, nombres únicos. Rutas estáticas preceden dinámicas; verifica rutas superpuestas, 405/HEAD/OPTIONS y errores.
5. `ApiFree::forwardResponse` pasa a false. Activa explícitamente para intermediarios de confianza. Si se usa constructor con URL, configura antes mediante instancia sin URL + exec. Sesiones compartidas solo con destino HTTPS y host/puerto autorizado; revisa proxies y `sessionHosts`.
6. `Api` requiere HTTPS para Bearer; los tokens se protegen frente a cambio de origen. `Api::bodyEncoding` predeterminado JSON para arrays/objetos (usa legacy si dependías de multipart). Ambos clientes aceptan tercer argumento null explícito para limpiar body. Verifica tipos de respuesta y errores.
7. Composer ahora solo exige PHP ^8.4; instala extensiones PDO/MySQL/cURL según uso. Actualiza dependencias en la aplicación tras publicar tag. No modificar `vendor` a mano.
8. Revisa CSRF, permisos, CORS y sesiones, ejecuta tests reales y despliega primero en entorno de pruebas.

## Preceptoria

El alias `use Dasintranet\Framework\Db as DB;` sustituye la clase global local una vez que elimines su carga. Si se necesita alias global durante migración, hazlo de forma explícita en la aplicación con `class_alias` y evita declarar dos clases DB. Identifica y autoriza instituto/subdominio en Preceptoria, construye la configuración genérica y llama a `Db::configure()` antes de primera consulta. Habilita `emulate_prepares => true` por los parámetros nominales repetidos. Traslada las opciones socket, collation, ssl_ca y sql_mode. No metas reglas de institutos dentro del framework. No se modificó ni se probó la aplicación Preceptoria con el nuevo paquete.

## Cambios de contrato

| 1.0.2 | 2.0.0 |
|---|---|
| `$db = new Db()` | `Db::configure(...)` opcional y llamadas estáticas |
| `$db->db()` | `Db::connection()` |
| `$db->query($sql,$params)` | `Db::query($sql,$params)` o helpers especializados |
| `$db->lastInsertId(): int` | `Db::lastInsertId(): string\|false` |
| `$db->transaction(fn($db)=>...)` | `Db::transaction(fn()=>...)` |
| `(new View())->extend(...)` | `View::extend(...)` |
| `ApiFree::$forwardResponse=true` | `false` |
| `$api->exec($url,$method,null)` conserva body | limpia body explícitamente |
| Bearer por HTTP permitido | rechazado |
| Ruta duplicada sobrescribe | excepción |
| 404 por método incorrecto | 405 con Allow |

La versión mayor es deliberada porque no se conserva la API de instancia de DB ni View. Se recomienda mantener el tag 1.0.2 para rollback.
