<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

require dirname(__DIR__, 3).'/vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

// Deliberately ignore .env and the project's normal connection. Require a
// dedicated local schema, a non-default port and a matching *server* UUID.
$port = filter_var(getenv('CHECKOUT_TEST_PORT'), FILTER_VALIDATE_INT);
$database = (string) getenv('CHECKOUT_TEST_DATABASE');
$uuid = (string) getenv('CHECKOUT_TEST_SERVER_UUID');
check(PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server', 'CLI only');
check($port > 1024 && $port < 65536 && $port !== 3306, 'Use a disposable MySQL instance on a separate port');
check((bool) preg_match('/^checkout_race_[a-z0-9_]{1,32}$/D', $database), 'Expected checkout_race_* database');
check((bool) preg_match('/^[a-f0-9-]{36}$/D', $uuid), 'Expected @@server_uuid');
check(strlen((string) getenv('CHECKOUT_TEST_SECRET')) >= 32, 'Provide an ephemeral shared test secret');

foreach ([
    // nWidart disables its module path cache in PHPUnit's "testing" mode.
    // Use the normal module cache when exercising real HTTP requests.
    'APP_ENV' => 'checkout-test', 'APP_DEBUG' => 'false', 'TENANCY_PACKAGE_ENABLED' => 'true',
    'APP_KEY' => 'base64:'.base64_encode(hash('sha256', 'app'.getenv('CHECKOUT_TEST_SECRET'), true)),
    'JWT_SECRET' => hash('sha256', 'jwt'.getenv('CHECKOUT_TEST_SECRET')),
    'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) $port,
    'DB_DATABASE' => $database, 'DB_URL' => '(null)', 'DB_SOCKET' => '(null)',
    'DB_USERNAME' => (string) getenv('CHECKOUT_TEST_USER'), 'DB_PASSWORD' => (string) getenv('CHECKOUT_TEST_PASSWORD'),
    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
    'BROADCAST_CONNECTION' => 'null', 'MAIL_MAILER' => 'array', 'LOG_CHANNEL' => 'null', 'BCRYPT_ROUNDS' => '4',
] as $key => $value) {
    $_SERVER[$key] = $_ENV[$key] = $value;
}
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
check(! $app->configurationIsCached(), 'Refusing to use cached settings');
$app->loadEnvironmentFrom('.env.checkout-test-unused');
if (PHP_SAPI === 'cli-server') {
    $app->instance('request', Request::capture());
    $app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();
} else {
    $app->make(Kernel::class)->bootstrap();
    // Laravel's CLI exception renderer can return exit code 0 outside
    // Artisan. A harness failure must always fail the invoking script.
    set_exception_handler(static function (Throwable $error): never {
        $message = $error instanceof RuntimeException && ! $error instanceof PDOException
            ? $error->getMessage() : $error::class;
        fwrite(STDERR, basename($error->getFile()).':'.$error->getLine().' '.$message.PHP_EOL);
        exit(1);
    });
}
check($app->environment('checkout-test') && DB::getDefaultConnection() === 'mysql', 'Invalid runtime');
$server = DB::selectOne('SELECT @@server_uuid AS uuid, DATABASE() AS db, VERSION() AS version');
check($server->uuid === $uuid && $server->db === $database && str_starts_with($server->version, '8.'), 'Wrong MySQL instance');

Http::preventStrayRequests();
Notification::fake();
Mail::fake();
Queue::fake();

return $app;
