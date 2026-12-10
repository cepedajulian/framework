<?php

declare(strict_types=1);

namespace Dasintranet\Framework;

use InvalidArgumentException;

final class Loader
{
    public static function boot(string|array $configuration): void
    {
        if (is_string($configuration)) {
            $directory = realpath($configuration);
            if ($directory === false || !is_dir($directory)) {
                throw new InvalidArgumentException('Application directory not found.');
            }
            $helper = $directory . '/controllers/functions.php';
            $configuration = ['views' => $directory . '/views', 'functions' => is_file($helper) ? [$helper] : [], 'routes' => glob($directory . '/routes/*.php') ?: []];
        }
        if (array_diff_key($configuration, array_flip(['views', 'functions', 'routes']))) {
            throw new InvalidArgumentException('Unknown Loader option.');
        }
        if (isset($configuration['views'])) {
            View::setPath($configuration['views']);
        }
        foreach (['functions', 'routes'] as $kind) {
            foreach ($configuration[$kind] ?? [] as $file) {
                if (!is_file($file)) {
                    throw new InvalidArgumentException('File not found: ' . $file);
                }
                require_once $file;
            }
        }
    }

    public static function run(string|array $configuration): void
    {
        self::boot($configuration);
        App::run();
    }
}
