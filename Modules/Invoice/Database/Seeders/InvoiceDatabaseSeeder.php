<?php

declare(strict_types=1);

namespace Modules\Invoice\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Invoice\App\Enums\InvoiceNumberingReset;
use Modules\Invoice\App\Models\InvoiceSetting;
use Modules\Tenant\App\Models\Tenant;

class InvoiceDatabaseSeeder extends Seeder
{
    /**
     * Seeds an enabled `InvoiceSetting` row (default numbering: monthly) for
     * every tenant that does not already have one, so invoicing works
     * out-of-the-box for seeded/demo tenants without a manual settings call.
     */
    public function run(): void
    {
        Tenant::query()->each(function (Tenant $tenant): void {
            InvoiceSetting::firstOrCreate(
                ['tenant_id' => $tenant->id],
                [
                    'is_enabled' => 1,
                    'numbering_reset' => InvoiceNumberingReset::MONTHLY->value,
                    'legal_name' => $tenant->name,
                ],
            );
        });
    }
}
