<?php

declare(strict_types=1);

namespace Modules\Commission\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Commission\App\Enums\CommissionRuleStatus;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Tenant\App\Models\Tenant;

/**
 * Default marketplace commission: 12% platform fee per tenant (Egypt typical).
 */
class CommissionSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('CommissionSeeder: no tenants — run TenantSeeder first.');

            return;
        }

        $created = 0;

        foreach ($tenants as $tenant) {
            $rule = CommissionRule::withoutGlobalScopes()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'vendor_id' => null,
                    'product_id' => null,
                    'category_id' => null,
                    'priority' => 100,
                ],
                [
                    'type' => CommissionRuleType::PERCENTAGE->value,
                    'value' => '12.00',
                    'status' => CommissionRuleStatus::ACTIVE->value,
                ]
            );

            if ($rule->wasRecentlyCreated) {
                $created++;
            }
        }

        $this->seedStatistics('CommissionSeeder', [
            'Tenants' => $tenants->count(),
            'Default rules created' => $created,
            'Rules in DB' => CommissionRule::withoutGlobalScopes()->count(),
        ]);
    }
}
