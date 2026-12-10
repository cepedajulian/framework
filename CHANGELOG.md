# Historial de cambios

**Español** · [English](CHANGELOG.en.md)

## 2.0.0 – Núcleo estático, modular y API REST

Base: ZIP 1.0.2 (21/11/2026). Actualización mayor incompatible de DB y View.

| Archivo | Cambios |
|---|---|
| `src/Db.php` | Clase estática única, PDO diferido, configuración avanzada, conexión/cursor/prepare, select/first/value/insert/update/delete, transacciones manuales y callback, validación de identificadores, query/find conservados, ID nativo. |
| `src/View.php` | Independiente de App, estática, layouts múltiples y legado, paths con alias, parciales, datos compartidos, escape/JSON, resolución segura y limpieza de buffers. |
| `src/Loader.php` | Directorio convencional o array de paths, carga única y flexible. |
| `src/App.php` | Grupos, middleware, rutas nombradas, restricciones, prioridad estática, base path, HEAD/OPTIONS/405, errores, CORS, callbacks estáticos y objetos Response. |
| `src/Api.php` | HTTPS Bearer, protección de origen, estado reiniciado, JSON, cabeceras, cuerpo crudo, tiempos y configuración. |
| `src/ApiFree.php` | Configuración HTTP ampliada, forwarding opt-in, destinos de sesión con puerto, limpieza de body. |
| `src/HttpClient.php` | Motor compartido, validación de URL/método/cabeceras, multipart, modos respuesta, límites y tiempos, TLS, sesión protegida. |
| `src/Controller.php` | Sin cambios. |
| `src/Request.php`, `src/Response.php` | Nuevas utilidades para peticiones y respuestas HTTP. |
| `src/Csrf.php`, `src/Token.php` | Nuevas utilidades de seguridad opcionales. |
| `composer.json` | PHP ^8.4; PDO/cURL como extensiones opcionales; sin nuevas dependencias. |
| `tests/`, `.github/workflows/tests.yml` | Pruebas de regresión, integración y CI para PHP 8.4/8.5. |
| `README.md`, `UPGRADE.md`, `examples/starter/` | Guía completa, migración y ejemplo mínimo. |

### Incompatibilidades

- Se elimina `new Db()` y `Db::db()`; solo API estática. `lastInsertId()` retorna string o false; callback transaction no recibe instancia.
- View deja de heredar App, uso estático. `layouts/app.php` tiene prioridad sobre los dos archivos antiguos.
- ApiFree deja de reenviar respuesta automáticamente; Api codifica arrays en JSON por defecto; null explícito limpia body. Se exige HTTPS para credenciales y se refuerza el aislamiento por origen.
- Rutas duplicadas rechazadas, prioridad estática, 405/Allow, HEAD sin cuerpo y opciones automáticas.

Ver [UPGRADE.md](UPGRADE.md) para migración detallada. Sin ORM, JWT propio, `.env`, estructura MVC obligatoria ni dependencias externas.

### Validación de esta entrega

Pruebas locales PHP 8.4.24: 25 comprobaciones DB simulado, 31 comprobaciones del núcleo, 35 comprobaciones de clientes HTTP simulados (incluye regresión ApiFree). Además, 5 comprobaciones HTTP entrantes reales con el servidor PHP integrado (JSON válido/inválido, HEAD, 405 y CORS). Pruebas reales de MariaDB/cURL y PHP 8.5 pendientes en entorno con extensiones correspondientes. CI incluida pero no ejecutada remotamente. No se modificó Preceptoria ni el repositorio remoto.

## 1.0.2 – Compatibilidad de ApiFree

- Reenvío automático de la sesión PHP activa a la misma instancia de la aplicación mediante HTTPS, sin reenviarla a hosts externos.
- Lista de hosts adicionales explícitamente permitidos para entornos multisitio (`sessionHosts`).
- Desbloqueo y reapertura de sesión durante peticiones HTTP internas.
- Soporte de body sin alterar para strings y arrays en modo `legacy`, con modos adicionales `json` y `form`.
- Respuesta disponible como JSON decodificado (`response`) y sin modificar (`rawBody`).
- Recuperación de estado (`status`) y cabeceras (`responseHeaders`), con reproducción limitada y segura de estado y cabeceras (`forwardResponse`).
- Se mantienen constructor y método `exec()` con los mismos tres parámetros y en idéntico orden.
- Tests de regresión sin servicios de red: `php tests/apifree_compat.php`.

**Limitaciones:** sesión PHP nativa y mismo almacenamiento de sesiones; destinos HTTPS; `ApiFree` continúa lanzando excepciones por errores de transporte, y la opción de reenviar el estado HTTP puede deshabilitarse con `forwardResponse = false`.
