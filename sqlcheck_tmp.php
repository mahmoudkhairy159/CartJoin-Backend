<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
$q = Modules\Product\App\Models\Product::filter(['tenantId' => 1, 'relevance' => 'mouse']);
echo "SQL: ".$q->toSql()."\n";
