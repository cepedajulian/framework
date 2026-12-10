<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Dasintranet\Framework\Loader;

Loader::run(dirname(__DIR__) . '/app');
