<?php

declare(strict_types=1);

use Dasintranet\Framework\Db as DB;

require __DIR__ . "/../src/Db.php";

// Simular PDO sin abrir una base de datos ni modificar registros reales.

class FixtureStatement extends PDOStatement{
    public array $params = [];
    public bool $closed = false;
    public int $mode = PDO::FETCH_DEFAULT;
    public int $executions = 0;
    private int $position = 0;

    public function __construct(private array $rows, private int $affected){}

    public function execute(?array $params = null): bool{
        $this->params = $params;
        $this->position = 0;
        $this->executions++;
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed{

        if (isset($this->rows[$this->position])){
            return $this->rows[$this->position++];
        }

        return false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array{
        $this->mode = $mode;

        if ($mode === PDO::FETCH_ASSOC){
            $rows = [];

            foreach ($this->rows as $row){
                $rows[] = (array) $row;
            }

            return $rows;
        }

        if ($mode === PDO::FETCH_COLUMN){
            $rows = [];

            foreach ($this->rows as $row){
                $rows[] = array_values((array) $row)[0];
            }

            return $rows;
        }

        return $this->rows;
    }

    public function fetchColumn(int $column = 0): mixed{
        $row = $this->fetch();

        if ($row === false){
            return false;
        }

        return array_values((array) $row)[$column];
    }

    public function columnCount(): int { return $this->rows ? 1 : 0; }

    public function rowCount(): int{
        return $this->affected;
    }

    public function closeCursor(): bool{
        $this->closed = true;
        return true;
    }

}

class FixtureConnection extends PDO{
    public array $rows = [];
    public int $affected = 3;
    public bool $active = false;
    public string $sql = '';
    public FixtureStatement $statement;

    public function __construct(){}

    public function prepare(string $query, array $options = []): PDOStatement|false{
        $this->sql = $query;
        $this->statement = new FixtureStatement($this->rows, $this->affected);
        return $this->statement;
    }

    public function lastInsertId(?string $name = null): string|false{
        return '45';
    }

    public function beginTransaction(): bool{
        $this->active = true;
        return true;
    }

    public function commit(): bool{
        $this->active = false;
        return true;
    }

    public function rollBack(): bool{
        $this->active = false;
        return true;
    }

    public function inTransaction(): bool{
        return $this->active;
    }

}

$pdo = new FixtureConnection();
$property = new ReflectionProperty(DB::class, 'pdo');
$checks = 0;
function checkDb(bool $ok, string $message): void {
    global $checks;
    if (!$ok) { throw new RuntimeException($message); }
    $checks++;
}
DB::configure(['database' => 'example', 'username' => 'user', 'password' => '']);
checkDb($property->getValue() === null && !DB::inTransaction(), 'Lazy connection');
$property->setValue(null, $pdo);
$pdo->rows = [(object) ['id' => 1], (object) ['id' => 2]];
checkDb(DB::connection() === $pdo && DB::connection() === $pdo, 'Shared connection');
$stmt = DB::cursor('SELECT :id, :id', ['id' => 1]);
checkDb(!$stmt->closed && $stmt->params === ['id' => 1], 'Cursor');
checkDb($stmt->fetch()->id === 1 && $stmt->fetch()->id === 2 && $stmt->fetch() === false, 'Cursor traversal');
$stmt->closeCursor();
checkDb(DB::select('SELECT id') === $pdo->rows && $pdo->statement->closed, 'Select');
checkDb(DB::select('SELECT id', [], PDO::FETCH_ASSOC) === [['id'=>1], ['id'=>2]], 'Associative');
checkDb(DB::select('SELECT id', [], PDO::FETCH_COLUMN) === [1,2], 'Column');
checkDb(DB::first('SELECT id')->id === 1 && $pdo->statement->closed, 'First');
checkDb(DB::value('SELECT id') === 1 && $pdo->statement->closed, 'Value');
checkDb(DB::query('SELECT id') === $pdo->rows, 'Query');
checkDb(DB::find('users', 1)->id === 1 && $pdo->sql === 'SELECT * FROM `users` WHERE `id` = ? LIMIT 1', 'Find');
try { DB::find('users; DROP TABLE users', 1); throw new LogicException('Expected identifier exception'); } catch (InvalidArgumentException) { $checks++; }
$stmt = DB::prepare('UPDATE users SET name = ?');
$stmt->execute(['A']); $stmt->execute(['B']);
checkDb($stmt->executions === 2, 'Reuse prepared statement');
$pdo->rows = [];
checkDb(DB::first('SELECT id') === false && DB::value('SELECT id') === false && DB::select('SELECT id') === [], 'Empty result');
checkDb(DB::insert('INSERT') === 3 && DB::update('UPDATE') === 3 && DB::delete('DELETE') === 3 && DB::query('UPDATE') === 3, 'Affected rows');
checkDb(DB::lastInsertId() === '45', 'PDO id');
checkDb(DB::beginTransaction() && DB::inTransaction(), 'Begin');
try { DB::disconnect(); throw new LogicException('Expected disconnect exception'); } catch (PDOException) { $checks++; }
try { DB::configure(['database' => 'other']); throw new LogicException('Expected configure exception'); } catch (PDOException) { $checks++; }
try { DB::beginTransaction(); throw new LogicException('Expected nested exception'); } catch (PDOException) { $checks++; }
checkDb(DB::commit() && !DB::inTransaction(), 'Commit');
checkDb(DB::transaction(fn() => 123) === 123 && !DB::inTransaction(), 'Callback commit');
try { DB::transaction(fn() => throw new LogicException('rollback')); } catch (LogicException $e) { checkDb($e->getMessage() === 'rollback' && !DB::inTransaction(), 'Callback rollback'); }
checkDb(DB::beginTransaction() && DB::rollBack(), 'Manual rollback');
DB::disconnect();
checkDb($property->getValue() === null, 'Disconnect');
echo "$checks DB checks passed\n";
