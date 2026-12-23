<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 3).'/vendor/autoload.php';

// Run as a normal, non-service user. No application or existing MySQL
// configuration is read, and no database reset command is used.
$mysqld = getenv('CHECKOUT_TEST_MYSQLD') ?: 'mysqld';
$socket = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) explode(':', stream_socket_get_name($socket, false))[1];
fclose($socket);
$parent = realpath(sys_get_temp_dir());
$dir = $parent.DIRECTORY_SEPARATOR.'checkout-mysql-'.bin2hex(random_bytes(16));
if ($port === 3306 || ! $parent || ! mkdir($dir, 0700)) {
    throw new RuntimeException('Could not reserve a temporary instance');
}
$options = [$mysqld, '--no-defaults', '--datadir='.$dir, '--bind-address=127.0.0.1', '--mysqlx=0', '--port='.$port];
if (PHP_OS_FAMILY === 'Windows') {
    $options[] = '--console';
}
$server = new Process([...$options, '--skip-log-bin', '--innodb-flush-log-at-trx-commit=2']);
$server->setTimeout(null);

try {
    (new Process([...$options, '--initialize-insecure']))->setTimeout(120)->mustRun();
    $server->start();
    $deadline = microtime(true) + 60;
    do {
        if (! $server->isRunning() || microtime(true) >= $deadline) {
            throw new RuntimeException('Temporary MySQL could not start: '.$server->getErrorOutput());
        }
        usleep(200000);
        try {
            $pdo = new PDO("mysql:host=127.0.0.1;port=$port", 'root', '', [PDO::ATTR_TIMEOUT => 1]);
        } catch (PDOException) {
            continue;
        }
    } while (! isset($pdo));

    $info = $pdo->query('SELECT @@datadir dir, @@server_uuid uuid, VERSION() version')->fetchObject();
    if (realpath($info->dir) !== $dir || ! str_starts_with($info->version, '8.')) {
        throw new RuntimeException('Unexpected MySQL data directory or version');
    }
    $secret = bin2hex(random_bytes(24));
    $pdo->exec("ALTER USER 'root'@'localhost' IDENTIFIED BY ".$pdo->quote($secret));
    $verified = true;
    foreach (['fresh' => ['prepare', 'run'], 'existing' => ['upgrade']] as $database => $scripts) {
        $pdo->exec("CREATE DATABASE checkout_race_$database");
        $env = [
            'CHECKOUT_TEST_PORT' => (string) $port, 'CHECKOUT_TEST_DATABASE' => 'checkout_race_'.$database,
            'CHECKOUT_TEST_SERVER_UUID' => $info->uuid, 'CHECKOUT_TEST_SECRET' => bin2hex(random_bytes(32)),
            'CHECKOUT_TEST_USER' => 'root', 'CHECKOUT_TEST_PASSWORD' => $secret,
        ];
        foreach ($scripts as $script) {
            (new Process([PHP_BINARY, __DIR__."/$script.php"], dirname(__DIR__, 3), $env))
                ->setTimeout(600)->mustRun(static function (string $type, string $output): void {
                    fwrite($type === Process::OUT ? STDOUT : STDERR, $output);
                });
        }
    }
} finally {
    if (isset($verified) && $server->isRunning()) {
        $pdo->exec('SHUTDOWN');
        $server->wait();
    }
    $server->stop();
    if (! $server->isRunning() && realpath($dir) === $dir && dirname($dir) === $parent && ! is_link($dir)) {
        (new Filesystem)->deleteDirectory($dir);
    }
}
