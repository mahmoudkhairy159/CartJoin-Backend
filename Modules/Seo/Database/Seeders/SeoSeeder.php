<?php

declare(strict_types=1);

namespace Modules\Seo\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Seo\App\Enums\SeoRedirectType;
use Modules\Seo\App\Models\SeoRedirect;
use Modules\Tenant\App\Models\Tenant;

/**
 * Common Egyptian storefront redirects (legacy Arabic/English paths).
 */
class SeoSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->limit(10)->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('SeoSeeder: no tenants — run TenantSeeder first.');

            return;
        }

        $created = 0;
        $redirects = [
            ['from' => '/home', 'to' => '/', 'type' => SeoRedirectType::MOVED_PERMANENTLY],
            ['from' => '/عن-الشركة', 'to' => '/pages/about-us', 'type' => SeoRedirectType::MOVED_PERMANENTLY],
            ['from' => '/old-shop', 'to' => '/collections/all', 'type' => SeoRedirectType::FOUND],
        ];

        foreach ($tenants as $tenant) {
            foreach ($redirects as $redirect) {
                $row = SeoRedirect::withoutGlobalScopes()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'from_path' => $redirect['from'],
                    ],
                    [
                        'to_path' => $redirect['to'],
                        'type' => $redirect['type']->value,
                        'is_active' => 1,
                        'hit_count' => 0,
                    ]
                );

                if ($row->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        $this->seedStatistics('SeoSeeder', [
            'Tenants (capped at 10)' => $tenants->count(),
            'Redirects created' => $created,
            'Redirects in DB' => SeoRedirect::withoutGlobalScopes()->count(),
        ]);
    }
}
