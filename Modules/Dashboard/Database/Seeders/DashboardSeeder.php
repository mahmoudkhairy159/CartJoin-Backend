<?php

declare(strict_types=1);

namespace Modules\Dashboard\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Currency\App\Models\Currency;
use Modules\Dashboard\App\Models\DashboardWidgetSnapshot;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;

/**
 * Sample tenant-admin dashboard widgets (EGP / Africa/Cairo day).
 */
class DashboardSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $egpId = Currency::query()->where('code', 'EGP')->value('id');
        $tenants = Tenant::query()->limit(5)->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('DashboardSeeder: no tenants.');

            return;
        }

        $created = 0;
        $skipped = 0;

        foreach ($tenants as $tenant) {
            $actorId = TenantAdmin::query()
                ->where('tenant_id', $tenant->id)
                ->orderBy('id')
                ->value('id');

            if ($actorId === null) {
                $skipped++;

                continue;
            }

            $row = DashboardWidgetSnapshot::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'guard' => 'tenant-api',
                    'actor_id' => $actorId,
                    'widget_key' => 'today_sales',
                    'period' => 'today',
                    'vendor_id' => null,
                    'currency_id' => $egpId,
                ],
                [
                    'payload' => [
                        'label' => 'مبيعات اليوم',
                        'amount' => '48250.75',
                        'orders' => 37,
                        'currency' => 'EGP',
                    ],
                    'generated_at' => $this->seedNow(),
                    'expires_at' => $this->seedNow()->addHours(6),
                ]
            );

            if ($row->wasRecentlyCreated) {
                $created++;
            }
        }

        $this->seedStatistics('DashboardSeeder', [
            'Widgets created' => $created,
            'Tenants skipped (no tenant admin)' => $skipped,
        ]);
    }
}
