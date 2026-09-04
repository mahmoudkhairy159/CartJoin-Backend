<?php

declare(strict_types=1);

namespace Modules\Webhook\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Tenant\App\Models\Tenant;
use Modules\Webhook\App\Models\TenantWebhook;

/**
 * Inactive demo webhooks (seed.test URLs) — never production endpoints.
 */
class WebhookSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->limit(10)->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('WebhookSeeder: no tenants.');

            return;
        }

        $created = 0;

        foreach ($tenants as $tenant) {
            $url = 'https://hooks.seed.test/egypt/tenant-'.$tenant->id.'/orders';

            $row = TenantWebhook::withoutGlobalScopes()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'url' => $url,
                ],
                [
                    'secret' => 'demo-webhook-secret-'.Str::random(24),
                    'events' => ['order.placed', 'order.paid', 'payment.succeeded'],
                    'is_active' => 0,
                    'consecutive_failures' => 0,
                ]
            );

            if ($row->wasRecentlyCreated) {
                $created++;
            }
        }

        $this->seedStatistics('WebhookSeeder', [
            'Webhooks created' => $created,
            'Webhooks in DB' => TenantWebhook::withoutGlobalScopes()->count(),
            'shipping_providers catalog rows' => DB::table('shipping_providers')->count(),
        ]);
    }
}
