<?php

declare(strict_types=1);

namespace Modules\Dashboard\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Currency\App\Models\Currency;
use Modules\Dashboard\App\Models\DashboardWidgetSnapshot;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Order\App\Enums\PaymentStatus;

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
        $tenants = Tenant::query()->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('DashboardSeeder: no tenants.');

            return;
        }

        if ($egpId === null) {
            $this->command?->warn('DashboardSeeder: EGP currency is unavailable.');

            return;
        }

        $today = CarbonImmutable::now('Africa/Cairo');
        $start = $today->startOfDay()->utc();
        $end = $today->addDay()->startOfDay()->utc();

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

            $orders = DB::table('orders')
                ->where('tenant_id', $tenant->id)
                ->where('currency_id', $egpId)
                ->where('placed_at', '>=', $start)
                ->where('placed_at', '<', $end)
                ->whereIn('payment_status', [PaymentStatus::PAID->value, PaymentStatus::PARTIAL_REFUND->value])
                ->get(['grand_total', 'refunded_total']);
            $sales = '0.00';
            foreach ($orders as $order) {
                $sales = bcadd($sales, bcsub((string) $order->grand_total, (string) ($order->refunded_total ?? '0.00'), 2), 2);
            }

            $row = DashboardWidgetSnapshot::query()->updateOrCreate(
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
                        'amount' => $sales,
                        'orders' => $orders->count(),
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
