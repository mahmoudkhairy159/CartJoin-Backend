<?php

declare(strict_types=1);

namespace Modules\SupportTicket\Database\Seeders;

use Illuminate\Database\Seeder;

class SupportTicketDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(SupportTicketSeeder::class);
    }
}
