<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Payment\App\Contracts\OrderOperationsPaymentRepositoryInterface;
use Modules\Payment\App\Models\OrderOperationsPaymentObservation;

final class OrderOperationsPaymentRepository extends CustomBaseRepository implements OrderOperationsPaymentRepositoryInterface
{
    public function model(): string
    {
        return OrderOperationsPaymentObservation::class;
    }

    public function rolloutAt(): ?string
    {
        return Schema::hasTable('order_operations_payment_rollout')
            ? DB::table('order_operations_payment_rollout')->where('id', 1)->value('recorded_at') : null;
    }

    public function append(array $row): void
    {
        DB::table('order_operations_payment_observations')->insertOrIgnore($row);
    }

    public function observations(int $tenantId, array $orderIds, array $invoiceIds, CarbonImmutable $asOf): Collection
    {
        $cutoff = $asOf->utc()->format('Y-m-d H:i:s.u');
        $sources = DB::table('order_operations_payment_observations')->select('payment_id')
            ->where('tenant_id', $tenantId)->where('recorded_at', '<', $cutoff)
            ->where(function ($query) use ($orderIds, $invoiceIds): void {
                $query->whereIn('order_id', $orderIds)->orWhereIn('invoice_id', $invoiceIds);
            });

        // Include every retained observation of a matched payment, including group drift.
        $rows = collect();
        DB::table('order_operations_payment_observations')->where('tenant_id', $tenantId)
            ->whereIn('payment_id', $sources)->where('recorded_at', '<', $cutoff)
            ->chunkById(200, function ($page) use ($rows): void {
                foreach ($page as $row) {
                    $rows->push($row);
                }
            });

        return $rows;
    }
}
