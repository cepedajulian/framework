<?php

declare(strict_types=1);

namespace Dasintranet\Framework;

use RuntimeException;

final class Csrf
{
    private const KEY = '_dasintranet_csrf';
    public static function token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Start a session before generating a CSRF token.');
        }
        if (!is_string($_SESSION[self::KEY] ?? null)) {
            $_SESSION[self::KEY] = Token::generate();
        }
        return $_SESSION[self::KEY];
    }
    public static function validate(mixed $token): bool
    {
        return session_status() === PHP_SESSION_ACTIVE && is_string($token) && is_string($_SESSION[self::KEY] ?? null) && hash_equals($_SESSION[self::KEY], $token);
    }
    public static function rotate(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Start a session before rotating a CSRF token.');
        }
        return $_SESSION[self::KEY] = Token::generate();
    }
}
