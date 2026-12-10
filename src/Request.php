<?php

declare(strict_types=1);

namespace Dasintranet\Framework;

final class Request
{
    private static ?string $body = null;

    public static function method(): string { return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'); }
    public static function uri(): string { return $_SERVER['REQUEST_URI'] ?? '/'; }
    public static function path(): string { return explode('?', self::uri(), 2)[0] ?: '/'; }
    public static function get(?string $key = null, mixed $default = null): mixed { return $key === null ? $_GET : ($_GET[$key] ?? $default); }
    public static function post(?string $key = null, mixed $default = null): mixed { return $key === null ? $_POST : ($_POST[$key] ?? $default); }
    public static function body(): string { return self::$body ??= (string) file_get_contents('php://input'); }
    public static function json(bool $assoc = true): mixed
    {
        try {
            return json_decode(self::body(), $assoc, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \UnexpectedValueException('Invalid JSON request body.', 400, $e);
        }
    }
    public static function header(string $name, ?string $default = null): ?string
    {
        $key = strtoupper(str_replace('-', '_', $name));
        return $_SERVER['HTTP_' . $key] ?? (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? ($_SERVER[$key] ?? $default) : $default);
    }
    public static function bearerToken(): ?string
    {
        $header = self::header('Authorization', $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null);
        return $header !== null && preg_match('/^Bearer[ \t]+([A-Za-z0-9._~+\/-]+=*)$/iD', $header, $m) ? $m[1] : null;
    }
    public static function isJson(): bool
    {
        $type = strtolower(trim(explode(';', self::header('Content-Type', '') ?? '')[0]));
        return $type === 'application/json' || str_ends_with($type, '+json');
    }
    public static function isAjax(): bool { return strcasecmp(self::header('X-Requested-With', '') ?? '', 'XMLHttpRequest') === 0; }
    public static function file(?string $key = null): mixed { return $key === null ? $_FILES : ($_FILES[$key] ?? null); }
    public static function ip(): ?string { return $_SERVER['REMOTE_ADDR'] ?? null; }
    public static function input(?string $key = null, mixed $default = null): mixed
    {
        if (in_array(self::method(), ['GET', 'HEAD'], true)) {
            $data = $_GET;
        } elseif (self::isJson()) {
            $data = self::json();
        } elseif (self::method() === 'POST') {
            $data = $_POST;
        } elseif (strtolower(trim(explode(';', self::header('Content-Type', '') ?? '')[0])) === 'application/x-www-form-urlencoded') {
            parse_str(self::body(), $data);
        } else {
            $data = [];
        }
        return $key === null ? $data : (is_array($data) ? ($data[$key] ?? $default) : $default);
    }
}
