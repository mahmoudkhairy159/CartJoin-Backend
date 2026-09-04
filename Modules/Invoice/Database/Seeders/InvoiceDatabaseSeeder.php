<?php

declare(strict_types=1);

namespace Modules\Invoice\Database\Seeders;

use Illuminate\Database\Seeder;

class InvoiceDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            InvoiceSettingSeeder::class,
            InvoiceSeeder::class,
            CreditNoteSeeder::class,
        ]);
    }
}
