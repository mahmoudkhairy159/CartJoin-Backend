<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Illuminate\Database\Seeder;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\Tenant\App\Models\Tenant;

/**
 * Sample pending returns against seeded orders (first match per tenant).
 */
class OrderReturnSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenants = Tenant::query()->limit(5)->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('OrderReturnSeeder: no tenants.');

            return;
        }

        $created = 0;

        foreach ($tenants as $index => $tenant) {
            $order = Order::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->orderByDesc('id')
                ->first(['id', 'user_id']);

            if ($order === null || $order->user_id === null) {
                continue;
            }

            $number = sprintf('RET-EG-%d-%04d', $tenant->id, $index + 1);

            $row = ReturnRequest::withoutGlobalScopes()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'return_number' => $number,
                ],
                [
                    'order_id' => $order->id,
                    'user_id' => $order->user_id,
                    'status' => ReturnStatus::PENDING->value,
                    'reason' => 'Item arrived damaged / المنتج وصل تالفاً',
                    'notes' => 'Customer in Cairo requesting COD refund path.',
                    'refund_method' => ReturnRefundMethod::ORIGINAL_PAYMENT->value,
                ]
            );

            if ($row->wasRecentlyCreated) {
                $created++;
            }
        }

        $this->seedStatistics('OrderReturnSeeder', [
            'Returns created' => $created,
            'Returns in DB' => ReturnRequest::withoutGlobalScopes()->count(),
        ]);
    }
}
