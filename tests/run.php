<?php

declare(strict_types=1);

foreach (['db.php', 'core.php', 'apifree_compat.php', 'db_integration.php'] as $test) {
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/' . $test), $status);
    if ($status !== 0) { exit($status); }
}
