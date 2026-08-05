<?php

declare(strict_types=1);

namespace Modules\Vendor\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Vendor\App\Models\TenantVendor;

/**
 * @extends Factory<TenantVendor>
 */
class TenantVendorFactory extends Factory
{
    protected $model = TenantVendor::class;

    public function definition(): array
    {
        return [
            'tenant_id' => 1,
            'vendor_id' => 1,
            'status' => 2, // APPROVED
            'commission_percentage' => '0.00',
        ];
    }
}
