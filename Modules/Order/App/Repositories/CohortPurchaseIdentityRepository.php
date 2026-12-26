<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\CohortPurchaseIdentityRepositoryInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;

final class CohortPurchaseIdentityRepository extends CustomBaseRepository implements CohortPurchaseIdentityRepositoryInterface
{
    public function model(): string
    {
        return Order::class;
    }

    public function retainOrder(Order $order): void
    {
        $guest = DB::table('users')->where('id', $order->user_id)->value('is_guest');
        DB::table('cohort_order_identities')->insertOrIgnore(['tenant_id' => $order->tenant_id, 'order_id' => $order->id,
            'invoice_id' => $order->invoice_id, 'user_id' => $order->user_id, 'is_guest' => (int) ($guest ?? 1),
            'is_test' => (int) config('reports.cohort_source_is_test', false), 'recorded_at' => now()]);
    }

    public function retainItem(OrderItem $item): void
    {
        DB::table('cohort_order_item_owners')->insertOrIgnore(['tenant_id' => $item->tenant_id, 'order_id' => $item->order_id,
            'order_item_id' => $item->id, 'vendor_id' => $item->vendor_id, 'recorded_at' => now()]);
    }

    public function chunk(?int $tenantId, ?int $vendorId, int $afterId, int $limit): array
    {
        return DB::table('orders as o')->leftJoin('cohort_order_identities as f', function ($join): void {
            $join->on('f.order_id', '=', 'o.id')->on('f.tenant_id', '=', 'o.tenant_id');
        })
            ->leftJoin('cohort_order_invoice_links as link', function ($join): void {
                $join->on('link.order_id', '=', 'o.id')->on('link.tenant_id', '=', 'o.tenant_id');
            })
            ->whereNull('o.replacement_for_return_id')
            ->when($tenantId !== null, fn ($q) => $q->where('o.tenant_id', $tenantId))->where('o.id', '>', $afterId)
            ->when($vendorId !== null, fn ($q) => $q->where(function ($q) use ($vendorId): void {
                $q->whereExists(fn ($s) => $s->selectRaw('1')->from('cohort_order_item_owners as own')->whereColumn('own.order_id', 'o.id')->whereColumn('own.tenant_id', 'o.tenant_id')->where('own.vendor_id', $vendorId))
                    ->orWhere(function ($q) use ($vendorId): void {
                        $q->whereNotExists(fn ($s) => $s->selectRaw('1')->from('cohort_order_item_owners as own')->whereColumn('own.order_id', 'o.id')->whereColumn('own.tenant_id', 'o.tenant_id'))
                            ->whereExists(fn ($s) => $s->selectRaw('1')->from('order_items as legacy')->whereColumn('legacy.order_id', 'o.id')->whereColumn('legacy.tenant_id', 'o.tenant_id')->where('legacy.vendor_id', $vendorId));
                    });
            }))
            ->orderBy('o.id')->limit($limit)->get(['o.id as order_id', 'o.tenant_id', 'o.invoice_id as legacy_invoice_id',
                'f.id as identity_id', 'f.invoice_id as original_invoice_id', 'link.recorded_at as invoice_link_recorded_at', DB::raw('COALESCE(f.invoice_id, link.invoice_id) as invoice_id'), 'f.user_id', 'f.is_guest', 'f.is_test', 'f.recorded_at'])->map(function ($r) use ($vendorId): array {
                    $row = (array) $r;
                    $row['seller_proven'] = $vendorId === null || DB::table('cohort_order_item_owners')->where(['tenant_id' => $row['tenant_id'], 'order_id' => $row['order_id'], 'vendor_id' => $vendorId])->exists();

                    return $row;
                })->all();
    }

    public function physicalTestOrders(int $tenantId, array $ids, CarbonInterface $exclusiveAsOf): array
    {
        // Retained physical receipts/history have second precision. Do not let SQLite's
        // text comparison treat an equal second as earlier than a ".000000" suffix.
        $cutoff = $exclusiveAsOf->copy()->utc()->format('Y-m-d H:i:s');
        $statuses = [OrderStatusCode::SHIPPED->value, OrderStatusCode::DELIVERED->value];
        $receipts = DB::table('order_fulfillment_receipts')->where('tenant_id', $tenantId)
            ->whereIn('order_id', $ids)->where('is_test', 1)->whereIn('target_status', $statuses)
            ->where(function ($query) use ($exclusiveAsOf, $cutoff): void {
                if (Schema::hasColumn('order_fulfillment_receipts', 'precise_recorded_at')) {
                    $query->where('precise_recorded_at', '<', $exclusiveAsOf->copy()->utc()->format('Y-m-d H:i:s.u'))
                        ->orWhere(fn ($old) => $old->whereNull('precise_recorded_at')->where('recorded_at', '<', $cutoff));
                } else {
                    $query->where('recorded_at', '<', $cutoff);
                }
            })->pluck('order_id');
        $history = DB::table('order_status_history')->where('tenant_id', $tenantId)
            ->whereIn('order_id', $ids)->where('is_test', 1)
            ->whereIn('to_status', [(string) OrderStatusCode::SHIPPED->value, (string) OrderStatusCode::DELIVERED->value,
                OrderStatus::SHIPPED->value, OrderStatus::DELIVERED->value])
            ->where('created_at', '<', $cutoff)->pluck('order_id');
        $result = $receipts->merge($history)->map(fn ($id): int => (int) $id)->unique()->sort()->values()->all();

        return $result;
    }

    public function attachInvoice(int $tenantId, int $orderId, int $invoiceId): void
    {
        // Legacy missing identity remains unknown; linking it cannot invent a placement receipt.
        if (! DB::table('cohort_order_identities')->where(['tenant_id' => $tenantId, 'order_id' => $orderId])->exists()) {
            return;
        }
        abort_unless(DB::table('orders')->where(['tenant_id' => $tenantId, 'id' => $orderId, 'invoice_id' => $invoiceId])->exists(), 404);
        DB::table('cohort_order_invoice_links')->insertOrIgnore(['tenant_id' => $tenantId, 'order_id' => $orderId, 'invoice_id' => $invoiceId, 'recorded_at' => now()]);
        abort_unless((int) DB::table('cohort_order_invoice_links')->where(['tenant_id' => $tenantId, 'order_id' => $orderId])->value('invoice_id') === $invoiceId, 409);
    }
}
