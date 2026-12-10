<?php

declare(strict_types=1);

namespace Dasintranet\Framework;

use InvalidArgumentException;
use RuntimeException;

final class Response
{
    private function __construct(public readonly int $status, public readonly array $headers, public readonly string $body, private readonly ?string $path = null)
    {
        if ($status < 200 || $status > 599) {
            throw new InvalidArgumentException('Invalid response status.');
        }
        foreach ($headers as $name => $value) {
            if (!is_string($name) || !preg_match('/^[A-Za-z0-9!#$%&\x27*+.^_`|~-]+$/D', $name) || !is_string($value) || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                throw new InvalidArgumentException('Invalid response header.');
            }
        }
    }
    public static function json(mixed $data, int $status = 200, array $headers = []): self { return new self($status, $headers + ['Content-Type' => 'application/json; charset=utf-8'], json_encode($data, JSON_THROW_ON_ERROR)); }
    public static function html(string $body, int $status = 200, array $headers = []): self { return new self($status, $headers + ['Content-Type' => 'text/html; charset=utf-8'], $body); }
    public static function text(string $body, int $status = 200, array $headers = []): self { return new self($status, $headers + ['Content-Type' => 'text/plain; charset=utf-8'], $body); }
    public static function noContent(array $headers = []): self { return new self(204, $headers, ''); }
    public static function redirect(string $url, int $status = 302): self
    {
        if (!in_array($status, [301,302,303,307,308], true) || $url === '') {
            throw new InvalidArgumentException('Invalid redirect.');
        }
        return new self($status, ['Location' => $url], '');
    }
    public static function file(string $path, string $type = 'application/octet-stream'): self
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Response file is not readable.');
        }
        return new self(200, ['Content-Type' => $type, 'Content-Length' => (string) filesize($path), 'X-Content-Type-Options' => 'nosniff'], '', $path);
    }
    public static function download(string $path, ?string $name = null, string $type = 'application/octet-stream'): self
    {
        $file = self::file($path, $type);
        $name ??= basename($path);
        $safe = preg_replace('/[^a-zA-Z0-9._-]/', '_', $name) ?: 'download';
        return new self(200, $file->headers + ['Content-Disposition' => 'attachment; filename="' . $safe . '"; filename*=UTF-8\'\'' . rawurlencode($name)], '', $path);
    }
    public function send(bool $head = false): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($head || in_array($this->status, [204,205,304], true)) {
            return;
        }
        if ($this->path !== null) {
            readfile($this->path);
        } else {
            echo $this->body;
        }
    }
}
