<?php

declare(strict_types=1);

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\DB;

require __DIR__.'/bootstrap.php';
require __DIR__.'/request.php';
app(ExceptionHandler::class)->reportable(function (Throwable $e): void {
    fprintf(STDERR, "%s %s:%s\n", $e::class, basename($e->getFile()), $e->getLine());
});

[$path, $headers, $body, $key, $barrier, $slot] = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
check(ctype_xdigit($barrier) && in_array($slot, [0, 1], true), 'Invalid transaction barrier');
$barrier = sys_get_temp_dir().'/checkout-'.$barrier;
$connection = DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
$ready = false;

// Wait inside the real HTTP request, immediately before its first tenant
// write lock. Neither worker can complete the operation ahead of setup.
DB::connection()->beforeExecuting(function (string $sql) use ($barrier, $slot, &$ready): void {
    if ($ready || ! str_contains($sql, 'from `tenants`') || ! str_contains($sql, 'for update')) {
        return;
    }
    $ready = true;
    check(DB::transactionLevel() > 0 && touch($barrier.$slot), 'Could not enter transaction barrier');
    $deadline = microtime(true) + 30;
    while (! is_file($barrier.(1 - $slot))) {
        check(microtime(true) < $deadline, 'Peer failed to reach transaction barrier');
        usleep(1000);
    }
});

[$status] = checkoutRequest($path, $headers, $body, $key, drop: true);
check($ready, 'Request did not reach the checkout barrier');
echo json_encode([$connection, $status], JSON_THROW_ON_ERROR);
