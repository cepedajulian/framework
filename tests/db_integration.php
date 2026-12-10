<?php

declare(strict_types=1);

use Dasintranet\Framework\Db;
require __DIR__ . '/../src/Db.php';
if (!in_array('mysql', PDO::getAvailableDrivers(), true) || getenv('DB_DATABASE') === false || getenv('DB_USERNAME') === false || getenv('DB_PASSWORD') === false) {
    echo "SKIP: requires pdo_mysql and DB_DATABASE, DB_USERNAME, DB_PASSWORD in a test database.\n";
    exit(0);
}
Db::configure(['host'=>getenv('DB_HOST') ?: '127.0.0.1', 'port'=>(int)(getenv('DB_PORT') ?: 3306), 'database'=>getenv('DB_DATABASE'), 'username'=>getenv('DB_USERNAME'), 'password'=>getenv('DB_PASSWORD'), 'emulate_prepares'=>true]);
function checkDb(bool $ok): void { if (!$ok) { throw new RuntimeException('Integration check failed.'); } }
// Temporary table scoped to this connection. Never modifies existing application tables.
Db::query('CREATE TEMPORARY TABLE dasintranet_test_' . ($suffix = bin2hex(random_bytes(5))) . ' (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50)) ENGINE=InnoDB');
$table = 'dasintranet_test_' . $suffix;
try {
    checkDb(Db::connection() === Db::connection());
    checkDb(Db::insert("INSERT INTO $table (name) VALUES (?)", ['Ana']) === 1);
    $id = Db::lastInsertId();
    checkDb(Db::find($table, $id)->name === 'Ana');
    checkDb((int) Db::value("SELECT COUNT(*) FROM $table WHERE id = :id OR id = :id", ['id'=>$id]) === 1);
    checkDb(Db::select("SELECT name FROM $table", [], PDO::FETCH_COLUMN) === ['Ana']);
    Db::transaction(fn() => Db::update("UPDATE $table SET name = ? WHERE id = ?", ['Eva', $id]));
    checkDb(Db::find($table, $id)->name === 'Eva');
    try { Db::transaction(function () use ($table) { Db::insert("INSERT INTO $table (name) VALUES (?)", ['Rollback']); throw new LogicException('rollback'); }); } catch (LogicException) {}
    checkDb((int) Db::value("SELECT COUNT(*) FROM $table") === 1);
    checkDb(Db::delete("DELETE FROM $table WHERE id = ?", [$id]) === 1);
    checkDb(Db::first("SELECT * FROM $table") === false);
    echo "MariaDB/MySQL integration checks passed.\n";
} finally { Db::query("DROP TEMPORARY TABLE IF EXISTS $table"); Db::disconnect(); }
