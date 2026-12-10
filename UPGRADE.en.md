# Migrating from 1.0.2 to 2.0.0

[Español](UPGRADE.md) · **English**

1. Back up the repository and run the 1.x tests. Extract the full framework ZIP over **the package root** (where `composer.json` is located), not inside `src/` or an application's `vendor/` directory. Extraction does not delete files.
2. Replace `new Db()` and all `$db->...` calls with `Db::...`. `db()` is removed; use `connection()` if you need PDO. `lastInsertId()` returns `string|false`, not a cached integer; read it after INSERT and before commit. `transaction(function ($db) {...})` becomes `transaction(function () {...})`; use `Db::...` inside. Nested transactions are not allowed. Legacy constants remain supported.
3. Replace `(new View())->render/extend` with `View::render/extend`. Inheritance `View extends App` is removed; use App for routes. `layouts/app.php` has priority; if absent, `appHead.php` and `appFooter.php` remain supported. Reserve `$content` for the layout and variables prefixed with `__` for internal use. Escape untrusted data.
4. Loader accepts the same string calls and the new array configuration; it now uses `require_once`. Register unique routes by method/path and unique names. Static routes precede dynamic routes; check overlapping routes, 405/HEAD/OPTIONS and error handling.
5. `ApiFree::forwardResponse` changes to false. Enable explicitly for trusted intermediaries. If you previously used the constructor with a URL, configure first using an instance without a URL followed by exec. Shared sessions are allowed only for HTTPS destinations with authorized host/port; review proxies and `sessionHosts`.
6. `Api` requires HTTPS for Bearer; tokens are protected against origin changes. `Api::bodyEncoding` defaults to JSON for arrays/objects (use legacy if you depended on multipart). Both clients accept an explicit third null argument to clear the body. Verify response types and errors.
7. Composer now requires only PHP ^8.4; install PDO/MySQL/cURL extensions according to usage. Update application dependencies to the published version. Do not edit `vendor` manually.
8. Review CSRF, permissions, CORS and sessions, run real integration tests and deploy to a test environment first.

## Preceptoria

The alias `use Dasintranet\Framework\Db as DB;` replaces the local global class after you remove its loading. If a global alias is needed during migration, explicitly create it in the application with `class_alias` and avoid declaring two DB classes. Identify and authorize the institution/subdomain in Preceptoria, build the generic configuration and call `Db::configure()` before the first query. Enable `emulate_prepares => true` for repeated named parameters. Transfer the socket, collation, ssl_ca and sql_mode options. Do not put institution-specific rules in the framework. Preceptoria was neither modified nor tested with the new package during the original delivery.

## Contract changes

| 1.0.2 | 2.0.0 |
|---|---|
| `$db = new Db()` | Optional `Db::configure(...)` and static calls |
| `$db->db()` | `Db::connection()` |
| `$db->query($sql,$params)` | `Db::query($sql,$params)` or specialized helpers |
| `$db->lastInsertId(): int` | `Db::lastInsertId(): string\|false` |
| `$db->transaction(fn($db)=>...)` | `Db::transaction(fn()=>...)` |
| `(new View())->extend(...)` | `View::extend(...)` |
| `ApiFree::$forwardResponse=true` | `false` |
| `$api->exec($url,$method,null)` retains body | Explicitly clears body |
| Bearer over HTTP allowed | Rejected |
| Duplicate route overwrites | Exception |
| 404 for wrong method | 405 with Allow |

A major version is deliberate because the DB and View instance APIs are not retained. Keep tag 1.0.2 for rollback.
