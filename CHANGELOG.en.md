# Changelog

[Español](CHANGELOG.md) · **English**

## 2.0.0 – Static, modular core and REST API

Baseline: 1.0.2 ZIP (2026-11-21). Major breaking update to DB and View.

| File | Changes |
|---|---|
| `src/Db.php` | Single static class, lazy PDO, advanced configuration, connection/cursor/prepare, select/first/value/insert/update/delete, manual and callback transactions, identifier validation, retained query/find, native insert ID. |
| `src/View.php` | Independent of App, static API, multiple and legacy layouts, aliased paths, partials, shared data, escaping/JSON, safe resolution and buffer cleanup. |
| `src/Loader.php` | Conventional directory or array of paths, flexible one-time loading. |
| `src/App.php` | Groups, middleware, named routes, constraints, static priority, base path, HEAD/OPTIONS/405, errors, CORS, static callbacks and Response objects. |
| `src/Api.php` | HTTPS Bearer, origin protection, state reset, JSON, headers, raw body, timing and configuration. |
| `src/ApiFree.php` | Expanded HTTP configuration, opt-in forwarding, session destinations with port, body clearing. |
| `src/HttpClient.php` | Shared engine, URL/method/header validation, multipart, response modes, limits and timing, TLS, protected sessions. |
| `src/Controller.php` | Unchanged. |
| `src/Request.php`, `src/Response.php` | New HTTP request and response utilities. |
| `src/Csrf.php`, `src/Token.php` | New optional security utilities. |
| `composer.json` | PHP ^8.4; PDO/cURL as optional extensions; no new dependencies. |
| `tests/`, `.github/workflows/tests.yml` | Regression and integration tests and CI for PHP 8.4/8.5. |
| `README.md`, `UPGRADE.md`, `examples/starter/` | Complete guide, migration and minimal example. |

### Breaking changes

- `new Db()` and `Db::db()` are removed; static API only. `lastInsertId()` returns string or false; the transaction callback receives no instance.
- View no longer extends App and is used statically. `layouts/app.php` takes priority over the two legacy files.
- ApiFree no longer forwards responses automatically; Api encodes arrays as JSON by default; explicit null clears the body. HTTPS is required for credentials and origin isolation is strengthened.
- Duplicate routes are rejected; static route priority, 405/Allow, HEAD without a body and automatic OPTIONS.

See [UPGRADE.en.md](UPGRADE.en.md) for detailed migration instructions. No ORM, built-in JWT, `.env`, mandatory MVC structure or external dependencies.

### Validation of the original delivery

Local PHP 8.4.24 tests: 25 mock DB checks, 31 core checks, 35 simulated HTTP client checks (including ApiFree regression). Also, 5 real inbound HTTP checks with the PHP built-in server (valid/invalid JSON, HEAD, 405 and CORS). Real MariaDB/cURL tests and PHP 8.5 remained pending in an environment with the corresponding extensions. CI was included but not run remotely as part of the original delivery. Preceptoria and the remote repository were not modified during that delivery.

## 1.0.2 – ApiFree compatibility

- Automatic forwarding of the active PHP session to the same application instance via HTTPS, without forwarding it to external hosts.
- Explicit allowlist of additional hosts for multisite environments (`sessionHosts`).
- Session unlocking and reopening during internal HTTP requests.
- Unmodified body support for strings and arrays in `legacy` mode, with additional `json` and `form` modes.
- Response available as decoded JSON (`response`) and unchanged (`rawBody`).
- Status (`status`) and headers (`responseHeaders`) available, with limited and safe forwarding of status and headers (`forwardResponse`).
- Constructor and `exec()` method retain the same three parameters in the same order.
- Regression tests without network services: `php tests/apifree_compat.php`.

**Limitations:** native PHP sessions and the same session storage; HTTPS destinations; `ApiFree` still throws exceptions on transport errors, and HTTP status forwarding can be disabled with `forwardResponse = false`.
