<?php

declare(strict_types=1);

namespace Modules\Reports\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Reports\App\Models\CommerceReportSnapshot;
use Modules\Tenant\App\Models\Tenant;

/**
 * Sample monthly GMV snapshots in EGP for demo dashboards.
 */
class ReportsSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenants = Tenant::query()->limit(5)->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('ReportsSeeder: no tenants.');

            return;
        }

        $created = 0;
        $start = $this->seedToday()->startOfMonth()->subMonth();
        $end = $start->copy()->endOfMonth();

        foreach ($tenants as $tenant) {
            $row = CommerceReportSnapshot::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'report_type' => 'sales_summary',
                    'period_granularity' => 'month',
                    'period_start' => $start->toDateString(),
                    'period_end' => $end->toDateString(),
                ],
                [
                    'data' => [
                        'currency' => 'EGP',
                        'gmv' => '1250000.50',
                        'orders' => 842,
                        'aov' => '1484.56',
                        'top_city' => 'Cairo',
                    ],
                    'generated_at' => $this->seedNow(),
                ]
            );

            if ($row->wasRecentlyCreated) {
                $created++;
            }
        }

        $this->seedStatistics('ReportsSeeder', [
            'Snapshots created' => $created,
        ]);
    }
}
