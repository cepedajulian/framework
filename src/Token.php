<?php

declare(strict_types=1);

namespace Dasintranet\Framework;

final class Token
{
    public static function generate(): string { return bin2hex(random_bytes(32)); }
    public static function hash(string $token): string { return hash('sha256', $token); }
    public static function verify(string $token, string $hash): bool { return hash_equals($hash, self::hash($token)); }
}
