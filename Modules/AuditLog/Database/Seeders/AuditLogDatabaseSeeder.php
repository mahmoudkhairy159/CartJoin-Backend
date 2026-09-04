<?php

declare(strict_types=1);

namespace Modules\AuditLog\Database\Seeders;

use Illuminate\Database\Seeder;

class AuditLogDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AuditLogSeeder::class);
    }
}
