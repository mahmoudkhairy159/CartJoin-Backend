<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Order\App\Enums\PaymentStatusCode;

final class ReconcileInvoiceCouponRedemptions implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId) {}

    public function handle(CouponRedemptionServiceInterface $redemptions): void
    {
        DB::table('coupon_redemptions as redemption')
            ->leftJoin('orders as legacy_order', function (JoinClause $join): void {
                $join->on('legacy_order.id', '=', 'redemption.order_id')
                    ->on('legacy_order.tenant_id', '=', 'redemption.tenant_id');
            })
            ->join('invoices as invoice', function (JoinClause $join): void {
                $join->on('invoice.id', '=', DB::raw('COALESCE(redemption.invoice_id, legacy_order.invoice_id)'))
                    ->on('invoice.tenant_id', '=', 'redemption.tenant_id');
            })
            ->where('redemption.tenant_id', $this->tenantId)
            ->where('redemption.status', CouponRedemptionStatus::PENDING->value)
            ->where(function (Builder $query): void {
                $query->whereIn('invoice.status', [
                    InvoiceStatus::CANCELLED->value, InvoiceStatus::PAID->value,
                    InvoiceStatus::CREDITED->value, InvoiceStatus::PARTIALLY_CREDITED->value,
                ])->orWhereExists(fn (Builder $payments) => $payments->selectRaw('1')
                    ->from('payments')->whereColumn('tenant_id', 'invoice.tenant_id')
                    ->where(fn (Builder $scope) => $scope->whereColumn('invoice_id', 'invoice.id')
                        ->orWhereIn('order_id', fn (Builder $orders) => $orders->select('id')->from('orders')
                            ->whereColumn('tenant_id', 'invoice.tenant_id')->whereColumn('invoice_id', 'invoice.id')))
                    ->whereIn('status', [
                        PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
                    ]));
            })
            ->select('redemption.id', 'invoice.id as invoice_id')
            ->chunkById(100, function ($batch) use ($redemptions): void {
                foreach ($batch->pluck('invoice_id')->unique() as $invoiceId) {
                    $redemptions->reconcileForInvoice($this->tenantId, (int) $invoiceId);
                }
            }, 'redemption.id', 'id');
    }
}
