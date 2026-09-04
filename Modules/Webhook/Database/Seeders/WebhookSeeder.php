<?php

declare(strict_types=1);

namespace Modules\Webhook\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Tenant\App\Models\Tenant;
use Modules\Webhook\App\Models\TenantWebhook;

/**
 * Inactive demo webhooks on the reserved example.com domain.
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
            $url = 'https://example.com/webhooks/egypt/tenant-'.$tenant->id.'/orders';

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
        ]);
    }
}
