<?php

declare(strict_types=1);

namespace Modules\Search\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Search\App\Models\SearchQueryLog;
use Modules\Tenant\App\Models\Tenant;

/**
 * Sample Arabic/English storefront search queries (Egypt).
 */
class SearchSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->limit(5)->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('SearchSeeder: no tenants.');

            return;
        }

        $queries = [
            ['query' => 'لابتوب', 'result_count' => 24],
            ['query' => 'iPhone', 'result_count' => 18],
            ['query' => 'تكييف', 'result_count' => 12],
            ['query' => 'سماعات بلوتوث', 'result_count' => 31],
            ['query' => 'Nike shoes', 'result_count' => 9],
        ];

        $created = 0;

        foreach ($tenants as $tenant) {
            foreach ($queries as $row) {
                $log = SearchQueryLog::withoutGlobalScopes()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'query' => $row['query'],
                    ],
                    [
                        'result_count' => $row['result_count'],
                        'filters_json' => ['locale' => 'ar', 'city' => 'Cairo'],
                    ]
                );

                if ($log->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        $this->seedStatistics('SearchSeeder', [
            'Query logs created' => $created,
        ]);
    }
}
