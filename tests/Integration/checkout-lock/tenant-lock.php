<?php

declare(strict_types=1);

// This experiment owns a disposable database. It never loads Laravel's .env.
$port = filter_var(getenv('CHECKOUT_TEST_PORT'), FILTER_VALIDATE_INT);
$password = getenv('MYSQL_PASSWORD');
if (!$port || $port < 1024 || $port > 65535 || !$password) {
    throw new RuntimeException('Run the test with the disposable MySQL runner.');
}

$connect = static fn (): PDO => new PDO(
    "mysql:host=127.0.0.1;port={$port};dbname=checkout_lock_test;charset=utf8mb4",
    'checkout_test',
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
);
$first = $connect();
$second = $connect();
$first->exec('CREATE TABLE tenants (id BIGINT PRIMARY KEY) ENGINE=InnoDB');
$first->exec('INSERT INTO tenants VALUES (1), (2)');

function lockTenant(PDO $db, int $id, bool $probe = false): void
{
    $sql = 'SELECT * FROM tenants WHERE id = ? FOR UPDATE'.($probe ? ' NOWAIT' : '');
    $statement = $db->prepare($sql);
    $statement->execute([$id]);
    if ((int) $statement->fetchColumn() !== $id) {
        throw new RuntimeException('Missing tenant fixture.');
    }
}

foreach (['commit', 'rollBack'] as $release) {
    $first->beginTransaction();
    $second->beginTransaction();
    try {
        // Keep the first checkout open while a second MySQL session tries both stores.
        lockTenant($first, 1);
        lockTenant($second, 2, true);

        try {
            lockTenant($second, 1, true);
            throw new RuntimeException('A second checkout entered the same critical section.');
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) !== 3572) { // MySQL ER_LOCK_NOWAIT
                throw $e;
            }
        }

        $first->{$release}();
        lockTenant($second, 1, true);
        echo "PASS {$release}: separate store available, same store blocked until release.\n";
    } finally {
        foreach ([$first, $second] as $db) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }
    }
}
