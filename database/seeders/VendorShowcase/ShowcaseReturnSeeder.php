<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Enums\VendorReturnRecommendation;
use Modules\OrderReturn\App\Models\ReturnItem;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\App\Models\ReturnShipment;
use Modules\OrderReturn\App\Models\ReturnStatusHistory;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Vendor\App\Models\Vendor;

/**
 * Full, terminal-state return-request chain for the showcase's `refunded`
 * order (see `ShowcaseCatalogSeeder` for the anchor tenant/vendor and
 * `ShowcaseOrderSeeder` for the order itself). `OrderReturnSeeder`'s native
 * convention only ever creates a bare PENDING `return_request` with none of
 * the child rows (see that class) — this seeder builds the whole chain
 * (`return_items`, `return_shipments`, `return_status_history`) for the one
 * order that already has a settled `Refund`/`RefundItem`/`CreditNote` behind
 * it, so the "customer returned it, vendor's stock got it back, refund
 * settled" story is fully wired end to end.
 *
 * `approved_by_type` actor choice: `return_requests.approved_by_type`'s own
 * migration comment documents the polymorphic contract explicitly as
 * "a tenant admin or a platform admin" — a vendor admin is not a valid
 * approver in this schema (return approval authority is deliberately kept
 * with the Tenant Admin / platform, mirroring Order's cancellation-authority
 * precedent — see `VendorReturnRecommendation`'s own doc comment, which
 * calls out that a vendor's verdict is advisory-only for exactly this
 * reason). So this seeder attributes `approved_by` to the showcase tenant's
 * own `TenantAdmin` (first admin on `TEN001`, resolved by natural key),
 * never the vendor.
 */
class ShowcaseReturnSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', ShowcaseCatalogSeeder::TENANT_CODE)->first();
        $vendor = Vendor::withoutGlobalScopes()
            ->where('slug', ShowcaseCatalogSeeder::VENDOR_SLUG)
            ->first();

        if (! $tenant || ! $vendor) {
            $this->command?->warn('ShowcaseReturnSeeder: anchor tenant/vendor not found.');

            return;
        }

        $order = Order::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('vendor_id', $vendor->id)
            ->where('order_number', 'like', 'SHOWCASE-%')
            ->where('status', OrderStatusCode::REFUNDED->value)
            ->orderBy('id')
            ->first();

        if ($order === null) {
            $this->command?->warn('ShowcaseReturnSeeder: run ShowcaseOrderSeeder first (no refunded showcase order found).');

            return;
        }

        $orderItems = OrderItem::withoutGlobalScopes()
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get();

        if ($orderItems->isEmpty()) {
            $this->command?->warn('ShowcaseReturnSeeder: refunded showcase order has no items.');

            return;
        }

        $approver = TenantAdmin::withoutGlobalScopes()
            ->where('email', 'mahmoud.khairy@mentmena.com')
            ->first()
            ?? TenantAdmin::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->orderBy('id')
                ->first();

        $now = $this->seedNow();
        $placedAt = ($order->placed_at ?? $order->created_at ?? $now->copy()->subDays(28))->copy();
        $approvedAt = $placedAt->copy()->addDay();
        $shippedAt = $placedAt->copy()->addDays(2);
        $receivedAt = $placedAt->copy()->addDays(4);
        $restockedAt = $placedAt->copy()->addDays(5);
        $refundedAt = $placedAt->copy()->addDays(6);

        $returnNumber = sprintf('RET-SHOWCASE-%03d-001', $tenant->id);

        $returnRequest = ReturnRequest::withoutGlobalScopes()->where('tenant_id', $tenant->id)
            ->where('return_number', $returnNumber)
            ->first();
        $existed = $returnRequest !== null;

        $returnRequest ??= new ReturnRequest;
        $returnRequest->forceFill([
            'tenant_id' => $tenant->id,
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'return_number' => $returnNumber,
            'status' => ReturnStatus::REFUNDED,
            'reason' => 'Customer changed mind after delivery; requested a full return and refund.',
            'notes' => 'Vendor showcase — full return lifecycle: approved, received, restocked, refunded.',
            'refund_method' => ReturnRefundMethod::ORIGINAL_PAYMENT,
            'approved_by_id' => $approver?->id,
            'approved_by_type' => $approver !== null ? TenantAdmin::class : null,
            'approved_at' => $approvedAt,
            'rejected_at' => null,
            'rejection_reason' => null,
            'exchange_order_id' => null,
            'received_at' => $receivedAt,
            'restocked_at' => $restockedAt,
            'refunded_at' => $refundedAt,
        ]);
        $returnRequest->save();

        $itemsCreated = 0;
        foreach ($orderItems as $orderItem) {
            $returnItem = ReturnItem::withoutGlobalScopes()->updateOrCreate(
                [
                    'return_request_id' => $returnRequest->id,
                    'order_item_id' => $orderItem->id,
                ],
                [
                    'variant_id' => $orderItem->variant_id,
                    'quantity_requested' => $orderItem->quantity,
                    'quantity_received' => $orderItem->quantity,
                    'condition' => ReturnItemCondition::GOOD,
                    'restock' => 1,
                    'vendor_recommendation' => VendorReturnRecommendation::APPROVE,
                    'inspection_notes' => 'Resellable condition — original packaging intact, no signs of use.',
                    'inspected_at' => $receivedAt->copy()->addHours(3),
                    'restocked_at' => $restockedAt,
                ]
            );
            $itemsCreated += $returnItem->wasRecentlyCreated ? 1 : 0;
        }

        $shipment = ReturnShipment::withoutGlobalScopes()->updateOrCreate(
            ['return_request_id' => $returnRequest->id],
            [
                'carrier' => 'Bosta',
                'tracking_number' => sprintf('EG-RET-SHOWCASE-%06d', $order->id),
                'tracking_url' => sprintf('https://track.example-eg.com/EG-RET-SHOWCASE-%06d', $order->id),
                'shipped_at' => $shippedAt,
                'received_at' => $receivedAt,
            ]
        );

        $historyCreated = 0;
        foreach ($this->historySteps() as $step) {
            [$from, $to, $comment, $occurredAt] = $step;
            $row = ReturnStatusHistory::withoutGlobalScopes()->firstOrCreate(
                [
                    'return_request_id' => $returnRequest->id,
                    'tenant_id' => $tenant->id,
                    'to_status' => $to->value,
                ],
                [
                    'from_status' => $from?->value,
                    'comment' => $comment,
                    'changed_by_type' => $approver !== null ? TenantAdmin::class : null,
                    'changed_by_id' => $approver?->id,
                    'created_at' => $this->occurredAtFor($to, $placedAt, $approvedAt, $receivedAt, $restockedAt, $refundedAt),
                ]
            );
            $historyCreated += $row->wasRecentlyCreated ? 1 : 0;
        }

        $this->seedStatistics('ShowcaseReturnSeeder', [
            'Tenant' => $tenant->code,
            'Vendor' => $vendor->slug,
            'Return request' => $returnRequest->return_number,
            'Return request created' => $existed ? 'no (updated)' : 'yes',
            'Return items created' => $itemsCreated,
            'Return shipment created' => $shipment->wasRecentlyCreated ? 'yes' : 'no (updated)',
            'Status history rows created' => $historyCreated,
        ]);
    }

    /**
     * @return list<array{0: ?ReturnStatus, 1: ReturnStatus, 2: string, 3: null}>
     */
    private function historySteps(): array
    {
        return [
            [null, ReturnStatus::PENDING, 'Customer submitted a return request.', null],
            [ReturnStatus::PENDING, ReturnStatus::APPROVED, 'Tenant admin approved the return request.', null],
            [ReturnStatus::APPROVED, ReturnStatus::RECEIVED, 'Returned package received at the warehouse.', null],
            [ReturnStatus::RECEIVED, ReturnStatus::RESTOCKED, 'Items inspected as resellable and restocked.', null],
            [ReturnStatus::RESTOCKED, ReturnStatus::REFUNDED, 'Refund issued to the customer\'s original payment method.', null],
        ];
    }

    private function occurredAtFor(
        ReturnStatus $to,
        Carbon $placedAt,
        Carbon $approvedAt,
        Carbon $receivedAt,
        Carbon $restockedAt,
        Carbon $refundedAt,
    ): Carbon {
        return match ($to) {
            ReturnStatus::PENDING => $placedAt,
            ReturnStatus::APPROVED => $approvedAt,
            ReturnStatus::RECEIVED => $receivedAt,
            ReturnStatus::RESTOCKED => $restockedAt,
            ReturnStatus::REFUNDED => $refundedAt,
            default => $placedAt,
        };
    }
}
