<?php

declare(strict_types=1);

use Illuminate\Http\Request;

if (PHP_SAPI !== 'cli-server' || $_SERVER['REMOTE_ADDR'] !== '127.0.0.1'
    || ! str_starts_with($_SERVER['REQUEST_URI'], '/api/user/v1/')) {
    http_response_code(404);
    exit;
}

$app = require __DIR__.'/bootstrap.php';
$app->handleRequest(Request::capture());
