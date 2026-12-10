<?php

declare(strict_types=1);

namespace Dasintranet\Framework;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class View
{
    private static ?string $path = null;
    private static array $paths = [];
    private static array $shared = [];
    private static string $layout = 'app';

    public static function setPath(string $path): void
    {
        self::$path = $path;
    }

    public static function getPath(): string
    {
        return self::$path ?? dirname(__DIR__) . '/app/views';
    }

    public static function addPath(string $alias, string $path): void
    {
        if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $alias)) {
            throw new InvalidArgumentException('Invalid view path alias.');
        }
        self::$paths[$alias] = $path;
    }

    public static function setLayout(string $layout): void
    {
        self::$layout = $layout;
    }

    public static function share(array $data): void
    {
        self::$shared = array_replace(self::$shared, $data);
    }

    public static function exists(string $name): bool
    {
        try {
            self::resolve($name);
            return true;
        } catch (InvalidArgumentException|RuntimeException) {
            return false;
        }
    }

    public static function render(string $viewFile, array $data = []): string
    {
        return self::capture([self::resolve($viewFile)], array_replace(self::$shared, $data));
    }

    public static function partial(string $viewFile, array $data = []): string
    {
        return self::render($viewFile, $data);
    }

    public static function extend(string $viewFile, array $data = [], ?string $layout = null): string
    {
        $name = $layout ?? self::$layout;
        $path = str_contains($name, '::') ? str_replace('::', '::layouts.', $name) : 'layouts.' . $name;
        $data = array_replace(self::$shared, $data);
        if (self::exists($path)) {
            $data['content'] = self::capture([self::resolve($viewFile)], $data);
            return self::capture([self::resolve($path)], $data);
        }
        if ($name === 'app' && self::exists('layouts.appHead') && self::exists('layouts.appFooter')) {
            return self::capture([self::resolve('layouts.appHead'), self::resolve($viewFile), self::resolve('layouts.appFooter')], $data);
        }
        throw new RuntimeException('Layout not found: ' . $name);
    }

    public static function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function json(mixed $value): string
    {
        return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    }

    private static function resolve(string $name): string
    {
        $base = self::getPath();
        if (str_contains($name, '::')) {
            [$alias, $name] = explode('::', $name, 2);
            $base = self::$paths[$alias] ?? throw new InvalidArgumentException('Unknown view path alias.');
        }
        if (!preg_match('~^[a-zA-Z0-9_-]+(?:[./][a-zA-Z0-9_-]+)*$~D', $name)) {
            throw new InvalidArgumentException('Invalid view name.');
        }
        $base = realpath($base);
        $path = $base === false ? false : realpath($base . '/' . str_replace('.', '/', $name) . '.php');
        if ($path === false || !is_file($path) || !str_starts_with($path, rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('View not found: ' . $name);
        }
        return $path;
    }

    private static function capture(array $paths, array $data): string
    {
        $level = ob_get_level();
        ob_start();
        try {
            (static function (array $__paths, array $__data): void {
                extract($__data, EXTR_SKIP);
                foreach ($__paths as $__path) {
                    require $__path;
                }
            })($paths, $data);
            while (ob_get_level() > $level + 1) {
                if (!ob_end_flush()) {
                    throw new RuntimeException('Cannot close nested view buffer.');
                }
            }
            if (ob_get_level() !== $level + 1) {
                throw new RuntimeException('View closed its rendering buffer.');
            }
            return (string) ob_get_clean();
        } catch (Throwable $e) {
            while (ob_get_level() > $level) {
                if (!ob_end_clean()) {
                    break;
                }
            }
            throw $e;
        }
    }
}
