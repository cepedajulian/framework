<?php

declare(strict_types=1);

use Dasintranet\Framework\ApiFree;
require __DIR__ . '/../src/HttpClient.php';
require __DIR__ . '/../src/ApiFree.php';
if (!extension_loaded('curl') || !getenv('TEST_HTTP_URL')) {
    echo "SKIP: requires curl and TEST_HTTP_URL pointing at tests/fixtures/http.php served locally.\n";
    exit(0);
}
$client = new ApiFree();
$client->shareSession = false;
$client->bodyEncoding = 'json';
$client->exec(getenv('TEST_HTTP_URL'), 'POST', ['name'=>'Ana']);
if ($client->status !== 201 || $client->response->data->name !== 'Ana') { throw new RuntimeException('Real HTTP JSON request failed.'); }
$client->maxResponseBytes = 2;
try { $client->exec(getenv('TEST_HTTP_URL'), 'GET', null); throw new LogicException('Expected size limit'); } catch (RuntimeException $e) { if (!str_contains($e->getMessage(), 'size limit')) { throw $e; } }
echo "Real HTTP integration checks passed.\n";
