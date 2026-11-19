<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;

final class CohortPurchaseIdentityRepository extends CustomBaseRepository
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
                    $row['fulfillment_is_test'] = DB::table('order_fulfillment_receipts')->where(['tenant_id' => $row['tenant_id'], 'order_id' => $row['order_id'], 'is_test' => 1])->whereIn('target_status', [4, 5])->exists()
                        || DB::table('order_status_history')->where(['tenant_id' => $row['tenant_id'], 'order_id' => $row['order_id'], 'is_test' => 1])->whereIn('to_status', [4, 5])->exists();

                    return $row;
                })->all();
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
