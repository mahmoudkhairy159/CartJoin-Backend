<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use App\Support\ApiPagination;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Coupon\App\Models\CouponRedemption;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Order\App\Contracts\OrderRepositoryInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderNote;
use Modules\Order\App\Models\OrderStatusHistory;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;

class OrderRepository extends CustomBaseRepository implements OrderRepositoryInterface
{
    private const LIST_COLUMNS = [
        'orders.id', 'orders.tenant_id', 'orders.user_id', 'orders.vendor_id', 'orders.currency_id',
        'orders.tenant_branch_id', 'orders.fulfillment_location_id',
        'orders.invoice_id', 'orders.order_number', 'orders.status', 'orders.payment_status',
        'orders.shipping_status', 'orders.grand_total', 'orders.placed_at', 'orders.created_at', 'orders.updated_at',
    ];

    public function listForAdmin(array $filters, ?string $sortBy, string $sortDirection, int $perPage): LengthAwarePaginator
    {
        return $this->getAll(
            filters: $filters,
            with: $this->listRelations() + [
                'tenant' => fn ($query) => $query->select('id')->with('translations:tenant_id,locale,name'),
                'vendor' => fn ($query) => $query->select('id')->with('translations:vendor_id,locale,name'),
            ],
            selected: self::LIST_COLUMNS,
            sortBy: $sortBy,
            sortDirection: $sortDirection,
        )->withSum('items as item_quantity', 'quantity')->paginate(ApiPagination::limit($perPage));
    }

    public function listForTenant(int $tenantId, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = $this->getAll(
            filters: array_merge($filters, ['tenantId' => $tenantId]),
            with: $this->listRelations($tenantId),
            selected: self::LIST_COLUMNS,
        )->where('orders.tenant_id', $tenantId);
        $branches = app(BranchStaffAccessInterface::class)->currentBranchIds($tenantId);
        if ($branches !== null) {
            $query->whereIn('orders.tenant_branch_id', $branches);
        }

        return $query->paginate(ApiPagination::limit($perPage));
    }

    public function listForVendor(int $tenantId, int $vendorId, array $filters, int $perPage): LengthAwarePaginator
    {
        $ownItems = fn ($query) => $query->where('order_items.tenant_id', $tenantId)->where('order_items.vendor_id', $vendorId);
        $filters = collect($filters)->mapWithKeys(fn ($value, string $key) => [Str::camel($key) => $value])->all();

        $query = $this->getAll(
            filters: array_intersect_key($filters, array_flip(['status', 'paymentStatus', 'shippingStatus', 'currencyId', 'amountRange', 'dateRange'])),
            with: $this->listRelations($tenantId),
            selected: self::LIST_COLUMNS,
        )->where('orders.tenant_id', $tenantId)->where('orders.vendor_id', $vendorId);
        if (is_string($filters['search'] ?? null) && trim($filters['search']) !== '') {
            $term = '%'.mb_substr(trim($filters['search']), 0, 100).'%';
            $query->where(fn ($orders) => $orders->whereLike('orders.order_number', $term)
                ->orWhereHas('user', fn ($buyer) => $buyer->whereLike('name', $term)));
        }
        if (is_scalar($filters['productId'] ?? null) && filter_var($filters['productId'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            $query->whereHas('items', fn ($items) => $ownItems($items)->where('product_id', (int) $filters['productId']));
        }

        return $query->withSum(['items as item_quantity' => $ownItems], 'quantity')
            ->withSum(['items as vendor_total' => $ownItems], 'line_total')
            ->paginate(ApiPagination::limit($perPage));
    }

    private function listRelations(?int $tenantId = null): array
    {
        return [
            'user' => fn ($query) => $query->select('id', 'name'),
            'invoice' => $this->invoiceReference($tenantId),
            'currency' => fn ($query) => $query->select('id', 'code', 'symbol')->with('translations:currency_id,locale,name'),
        ];
    }

    public function findForConfirmation(int $id, ?int $tenantId): Order
    {
        return DB::transaction(function () use ($id, $tenantId): Order {
            $order = Order::query()->whereKey($id)
                ->when($tenantId !== null, fn ($orders) => $orders->where('tenant_id', $tenantId))
                ->firstOrFail(['id', 'tenant_id', 'order_number', 'status', 'payment_status', 'currency_id',
                    'placed_at', 'payable_total', 'refunded_total']);

            return $order->load([
                'currency:id,code',
                'items' => fn ($items) => $items->where('tenant_id', $order->tenant_id)->orderBy('id')
                    ->select('id', 'order_id', 'product_name', 'variant_name', 'sku', 'quantity', 'refunded_qty'),
            ]);
        });
    }

    public function lockedForMutation(int $tenantId, int $orderId): Order
    {
        Tenant::withoutActiveScope()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

        return Order::where('tenant_id', $tenantId)->whereKey($orderId)->lockForUpdate()->firstOrFail();
    }

    public function findScoped(int $tenantId, int $orderId): Order
    {
        return Order::where('tenant_id', $tenantId)->whereKey($orderId)->firstOrFail();
    }

    public function staffMember(int $tenantId, int $actorId): ?TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->find($actorId);
    }

    public function activeStaff(Order $order, int $actorId): TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $order->tenant_id)->where('is_active', 1)
            ->where('blocked', 0)->whereNull('deleted_by_user_at')->findOrFail($actorId);
    }

    public function buyerOwnsInvoice(Order $order, int $buyerId): bool
    {
        return $order->invoice()->where('tenant_id', $order->tenant_id)->where('user_id', $buyerId)->exists();
    }

    public function pendingOrderCoupons(Order $order): Collection
    {
        return CouponRedemption::query()->where('tenant_id', $order->tenant_id)
            ->where('order_id', $order->id)->whereNull('invoice_id')
            ->where('status', CouponRedemptionStatus::PENDING->value)
            ->orderBy('coupon_id')->orderBy('id')->get();
    }

    public function lockedReservations(Order $order, ?int $confirmedVariantId = null): Collection
    {
        $query = InventoryReservation::query()->where('tenant_id', $order->tenant_id)
            ->where('referenceable_type', $order->getMorphClass())->where('referenceable_id', $order->id);
        if ($confirmedVariantId !== null) {
            $query->where('variant_id', $confirmedVariantId)->where('status', InventoryReservationStatus::CONFIRMED->value);
        }

        return $query->orderBy('id')->lockForUpdate()->get();
    }

    public function refreshLocked(Order $order): void
    {
        $order->refresh();
    }

    public function transition(Order $order, OrderStatus $status): void
    {
        $this->persist($order, ['status' => $status]);
    }

    public function recordTransition(Order $order, array $attributes): OrderStatusHistory
    {
        return $this->requireStored($order->statusHistory()->create(['tenant_id' => $order->tenant_id] + $attributes));
    }

    public function recordNote(Order $order, array $attributes): OrderNote
    {
        return $this->requireStored($order->notes()->create(['tenant_id' => $order->tenant_id] + $attributes));
    }

    public function scheduleCancellationRefund(Order $order, ?string $lateCapture = null): void
    {
        $attributes = ['cancellation_refund_requested_at' => now(), 'cancellation_refund_retry_at' => now()];
        if ($lateCapture !== null) {
            $attributes['late_cancellation_capture_amount'] = $lateCapture;
        }
        $this->persist($order, $attributes);
    }

    public function flagSettlementReview(Order $order): void
    {
        $this->persist($order, ['settlement_review_at' => now()]);
    }

    public function recordWalletFailure(Order $order, string $error, int $attempts, ?DateTimeInterface $retryAt): void
    {
        $this->persist($order, [
            'wallet_settlement_error' => $error,
            'wallet_settlement_attempts' => $attempts,
            'wallet_settlement_retry_at' => $retryAt,
            'wallet_settlement_blocked_at' => $retryAt === null ? now() : null,
        ]);
    }

    public function recordGiftCardFailure(Order $order, string $error, int $attempts, ?DateTimeInterface $retryAt): void
    {
        $this->persist($order, [
            'gift_card_settlement_error' => $error,
            'gift_card_settlement_attempts' => $attempts,
            'gift_card_settlement_retry_at' => $retryAt,
            'gift_card_settlement_blocked_at' => $retryAt === null ? now() : null,
        ]);
    }

    public function retryWallet(Order $order): void
    {
        $this->persist($order, ['wallet_settlement_blocked_at' => null, 'wallet_settlement_retry_at' => now()]);
    }

    public function retryGiftCard(Order $order): void
    {
        $this->persist($order, ['gift_card_settlement_blocked_at' => null, 'gift_card_settlement_retry_at' => now()]);
    }

    public function completeSettlement(Order $order, PaymentStatus $paymentStatus): void
    {
        $this->persist($order, [
            'settlement_completed_at' => now(),
            'wallet_settlement_blocked_at' => null,
            'wallet_settlement_error' => null,
            'wallet_settlement_retry_at' => null,
            'gift_card_settlement_blocked_at' => null,
            'gift_card_settlement_error' => null,
            'gift_card_settlement_retry_at' => null,
            'settlement_review_at' => null,
            'payment_status' => $paymentStatus,
        ]);
    }

    public function markPaymentFailed(Order $order, bool $cancel): void
    {
        $state = ['payment_status' => PaymentStatus::FAILED];
        if ($cancel) {
            $state['status'] = OrderStatus::CANCELLED;
        }
        $this->persist($order, $state);
    }

    public function markTendersCommitted(Order $order): void
    {
        $this->persist($order, ['internal_tenders_committed_at' => now()]);
    }

    /** Settlement fields are intentionally guarded against ordinary mass assignment. */
    private function persist(Order $order, array $changes): void
    {
        if (! $order->exists || ! $order->forceFill($changes)->save()) {
            throw new \RuntimeException('Required order update was rejected.');
        }
    }

    private function invoiceReference(?int $tenantId): \Closure
    {
        return static fn ($query) => $query->select('id', 'invoice_number')
            ->when($tenantId !== null, fn ($invoice) => $invoice->where('tenant_id', $tenantId));
    }

    private function orderRelations(int $tenantId): array
    {
        $inTenant = static fn ($query) => $query->where('tenant_id', $tenantId);

        return ['items' => $inTenant, 'addresses' => $inTenant, 'statusHistory' => $inTenant];
    }

    public function loadMissingItems(Order $order): void
    {
        $order->loadMissing(['items' => fn ($items) => $items->where('tenant_id', $order->tenant_id)]);
    }

    public function afterMutation(Order $order): Order
    {
        return Order::where('tenant_id', $order->tenant_id)
            ->with($this->orderRelations((int) $order->tenant_id))
            ->findOrFail($order->getKey());
    }

    public function withTenantInvoiceId(Order $order): Order
    {
        // Mutation responses include an ID, but omit the invoice number.
        if ($order->invoice_id !== null) {
            $order->loadAggregate([
                'invoice as tenant_invoice_id' => fn ($query) => $query->where('tenant_id', $order->tenant_id),
            ], 'id');
        }

        return $order;
    }

    public function idsForInvoice(int $tenantId, int $invoiceId): array
    {
        return Order::where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)
            ->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function listForUser(int $userId, int $tenantId, array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->getAll(
            filters: [...$filters, 'tenantId' => $tenantId, 'userId' => $userId],
            with: $this->orderRelations($tenantId),
        )->where('orders.tenant_id', $tenantId)->where('orders.user_id', $userId)
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findForUser(int $userId, int $tenantId, int $id): ?Order
    {
        return Order::where('tenant_id', $tenantId)->where('user_id', $userId)
            ->with($this->orderRelations($tenantId) + ['notes' => fn ($query) => $query->where('tenant_id', $tenantId)])
            ->find($id);
    }

    public function findForTenantStaff(int $tenantId, int $orderId, bool $withInvoice = false): Order
    {
        $branches = app(BranchStaffAccessInterface::class)->currentBranchIds($tenantId);
        $relations = $this->orderRelations($tenantId) + [
            'user', 'vendor.translations', 'notes' => fn ($query) => $query->where('tenant_id', $tenantId),
        ];
        if ($withInvoice) {
            $relations['invoice'] = $this->invoiceReference($tenantId);
        }

        return Order::where('tenant_id', $tenantId)
            ->when($branches !== null, fn ($query) => $query->whereIn('tenant_branch_id', $branches))
            ->with($relations)
            ->findOrFail($orderId);
    }

    public function findForVendor(int $tenantId, int $vendorId, int $id): ?Order
    {
        return Order::where('tenant_id', $tenantId)
            ->where('id', $id)
            ->where('vendor_id', $vendorId)
            ->with([
                'user',
                // Resolves OrderResource's `currency` embed.
                'currency',
                'items' => fn ($query) => $query->where('tenant_id', $tenantId)->where('vendor_id', $vendorId),
                'addresses' => fn ($query) => $query->where('tenant_id', $tenantId),
                'statusHistory' => fn ($query) => $query->where('tenant_id', $tenantId),
                'payments' => fn ($query) => $query->where('payments.tenant_id', $tenantId),
                'invoice' => $this->invoiceReference($tenantId),
            ])
            ->first();
    }

    public function model(): string
    {
        return Order::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
