<?php

declare(strict_types=1);

namespace Modules\Invoice\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Invoice\App\Enums\InvoiceNumberingReset;
use Modules\Invoice\App\Models\InvoiceSetting;
use Modules\Tenant\App\Models\Tenant;

/**
 * Seeds the invoicing configuration required before checkout can issue an
 * immutable invoice snapshot.
 */
class InvoiceSettingSeeder extends Seeder
{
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
