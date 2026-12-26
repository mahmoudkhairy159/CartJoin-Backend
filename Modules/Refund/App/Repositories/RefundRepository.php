<?php

declare(strict_types=1);

namespace Modules\Refund\App\Repositories;

use App\Support\ApiPagination;
use App\Support\ListDateRange;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Payment\App\Reconciliation\ReconciliationKind;
use Modules\Refund\App\Contracts\RefundRepositoryInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;

class RefundRepository extends CustomBaseRepository implements RefundRepositoryInterface
{
    public function standaloneRefundLegs(int $tenantId, int $orderId, int $refundId): EloquentCollection
    {
        $scope = Refund::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->whereHas('command', fn ($query) => $query->where('tenant_id', $tenantId)->where('order_id', $orderId)->whereNull('source_type'));
        $selected = (clone $scope)->effectiveLegs()->whereKey($refundId)->lockForUpdate()->firstOrFail();

        return $scope->effectiveLegs()->where('refund_command_id', $selected->refund_command_id)
            ->with('items')->orderBy('id')->lockForUpdate()->get();
    }

    public function hasUnattributedStandaloneRefund(int $tenantId, int $orderId, array $lineIds): bool
    {
        return Refund::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)->effectiveLegs()
            ->whereIn('status', [RefundStatus::PENDING, RefundStatus::MANUAL_PENDING, RefundStatus::SUCCEEDED])
            ->whereHas('items', fn ($query) => $query->whereIn('order_item_id', $lineIds)->where('quantity', '>', 0))
            ->where(fn ($query) => $query->whereNull('refund_command_id')->orWhereHas('command', fn ($command) => $command->whereNull('source_type')))
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('return_requests')
                ->where('tenant_id', $tenantId)->where('order_id', $orderId)
                ->whereColumn('reconciled_refund_command_id', 'refunds.refund_command_id'))
            ->exists();
    }

    public function model(): string
    {
        return Refund::class;
    }

    public function findDispatchedTestRefund(int $tenantId, int $paymentId, int $refundId, int $buyerId): ?Refund
    {
        return Refund::query()
            ->where('tenant_id', $tenantId)
            ->where('payment_id', $paymentId)
            ->whereKey($refundId)
            ->whereNotNull('provider_refund_id')
            ->where('provider_refund_id', 'like', 'CJTEST-REFUND-%')
            ->whereHas('order', fn ($query) => $query->where('tenant_id', $tenantId)->where('user_id', $buyerId))
            ->first();
    }

    public function fileFields(): array
    {
        return [];
    }

    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return Refund::where('tenant_id', $tenantId)
            ->with(['order:id,order_number', 'payment:id,provider_transaction_id', 'giftCardAllocations.credit.giftCard', 'giftCardAllocations.redemption'])
            ->filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findById(int $id, int $tenantId): ?Refund
    {
        return Refund::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->with(['order:id,order_number', 'payment:id,provider_transaction_id', 'giftCardAllocations.credit.giftCard', 'giftCardAllocations.redemption'])
            ->first();
    }

    /**
     * Every relation the platform-admin show screen names is eager-loaded here
     * — the controller must NOT re-`load()` on top of this, or the same rows
     * are fetched twice.
     *
     * `tenant` and `order.vendor` are loaded whole (plus `translations`)
     * rather than column-projected: both `name`s are Astrotomic-translatable
     * attributes living in a side table, so a `tenant:id,name` style select
     * would resolve to nothing. `tenants.code` / `vendors.slug` are plain
     * columns and stay available as stable fallbacks.
     *
     * The invoice is reached through the order (`orders.invoice_id`, which is
     * NULLABLE) — there is no `refunds.invoice_id`; see `Refund::invoice()`.
     */
    public function findGlobal(int $id): ?Refund
    {
        return Refund::query()
            ->with([
                'order',
                'order.invoice',
                'order.user',
                'order.vendor',
                'order.vendor.translations',
                'payment',
                'tenant',
                'tenant.translations',
                'currency',
                'initiatedBy',
                'settledBy',
                'withdrawnBy',
                'items',
                'items.orderItem',
                'statusHistory',
                'statusHistory.changedBy',
            ])
            ->find($id);
    }

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        // Platform-admin surface only — deliberately unscoped by tenant.
        // `currency` rides along so rows can render the currency code without
        // N+1 lookups; `order` so rows can render the human order number
        // instead of a raw id, and `tenant` so the owning-tenant column has a
        // name (translatable → loaded whole, never column-projected). The
        // resource embeds each conditionally (whenLoaded).
        return Refund::query()
            ->with([
                'currency:id,code,symbol',
                'order:id,order_number',
                'tenant',
                'tenant.translations',
            ])
            ->filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function create(array $data): Refund
    {
        $refund = parent::createOne($data);
        if (! $refund instanceof Refund || ! $refund->exists) {
            throw new \RuntimeException('Failed to persist Refund.');
        }

        return $refund;
    }

    /**
     * $id is intentionally untyped — BaseRepository::update(array $attributes, $id)
     * declares it without a type, and PHP's LSP override rules forbid a child
     * class from adding a parameter type a concrete parent left untyped
     * (unlike interfaces, this is a hard fatal error, not a lint warning).
     */
    /**
     * BaseRepository::updateOne() returns a bool (false when the write
     * failed), not the model — returning it straight through from a method
     * typed `: Refund` raised
     * "Return value must be of type Refund, false returned" and turned
     * every update into a 500. The row is re-read and returned; a failed
     * write raises instead of silently reporting success.
     */
    public function update(array $data, $id): Refund
    {
        if (parent::updateOne($data, (int) $id) === false) {
            throw new \RuntimeException('Failed to update Refund ['.$id.'].');
        }

        return $this->applyTenantPredicate(Refund::query())->findOrFail((int) $id);
    }

    /**
     * Vendor ownership scope: refunds → refund_items → order_items, matched
     * primarily on order_items.vendor_id — the immutable snapshot written at
     * checkout (AUTH-001). A historical refund line must stay visible to the
     * vendor who actually sold it regardless of later catalog mutation or
     * deletion.
     *
     * Rows written before the snapshot existed (vendor_id IS NULL) fall back
     * to the legacy products.vendor_id join so pre-existing data keeps
     * working until the backfill migration reaches them.
     *
     * The vendor match is expressed as a whereIn(subquery) rather than a real
     * SQL JOIN so the returned Builder stays a plain, unjoined `refunds`
     * query: `refunds`, `order_items`, and `products` all have a `tenant_id`
     * column, and `refunds` / `order_items` both have `order_id` — a real
     * join would make those columns ambiguous the moment a caller applies
     * RefundFilter (tenantId/orderId) on top of this Builder.
     */
    public function whereOwnedByVendor(int $vendorId, int $tenantId): Builder
    {
        // whereIn(Closure) hands the callback a plain query Builder (a fresh
        // sub-query context), not an Eloquent Builder — no type hint here to
        // avoid a TypeError against Illuminate\Database\Eloquent\Builder.
        return Refund::where('tenant_id', $tenantId)
            ->whereIn('id', function ($query) use ($vendorId, $tenantId): void {
                $query->select('refund_items.refund_id')
                    ->from('refund_items')
                    ->join('order_items', 'order_items.id', '=', 'refund_items.order_item_id')
                    ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
                    ->where(function ($vendorMatch) use ($vendorId): void {
                        $vendorMatch->where('order_items.vendor_id', $vendorId)
                            ->orWhere(function ($legacy) use ($vendorId): void {
                                $legacy->whereNull('order_items.vendor_id')
                                    ->where('products.vendor_id', $vendorId);
                            });
                    })
                    ->where('order_items.tenant_id', $tenantId);
            });
    }

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->vendorReferences($vendorId, $tenantId)
            ->filter(array_intersect_key($filters, array_flip(['orderId', 'paymentId', 'status'])));

        // The vendor portal searches the order number. Refund reasons and
        // processing failures are private even when the seller owns a line.
        $number = trim($filters['search'] ?? '');
        if ($number !== '') {
            $query->whereHas('order', fn ($order) => $order->where('tenant_id', $tenantId)
                ->whereLike('order_number', "%{$number}%"));
        }
        if (isset($filters['dateRange'])) {
            ListDateRange::apply($query, $filters['dateRange'], 'refunds.created_at');
        }

        return $query->latest()->paginate(ApiPagination::limit($perPage));
    }

    public function findForVendor(int $vendorId, int $tenantId, int $refundId): ?Refund
    {
        return $this->vendorReferences($vendorId, $tenantId)->find($refundId);
    }

    private function vendorReferences(int $vendorId, int $tenantId): Builder
    {
        return $this->whereOwnedByVendor($vendorId, $tenantId)->with([
            'currency',
            'order' => fn ($order) => $order->where('tenant_id', $tenantId)->select('id', 'order_number'),
            'payment' => fn ($payment) => $payment->where('tenant_id', $tenantId)->select('id', 'provider_transaction_id'),
        ]);
    }

    /**
     * Eager-load ONLY the refund lines this vendor owns.
     *
     * A refund header on a multi-vendor order covers other vendors' order
     * items too. Passing the refund's ownership check earns visibility of the
     * vendor's own lines — not of a competitor's quantities and amounts — so
     * the item relation is constrained by the same product_id → vendor_id hop
     * whereOwnedByVendor() uses.
     */
    public function loadVendorItems(Refund $refund, int $vendorId, int $tenantId): Refund
    {
        return $refund->load($this->vendorItemsRelation($vendorId, $tenantId));
    }

    /**
     * Collection-wide counterpart of {@see loadVendorItems()}.
     *
     * Loading a paginated page row-by-row costs one `refund_items` query per
     * refund (N+1); `EloquentCollection::load()` issues exactly ONE for the
     * whole page with the same vendor constraint, so a vendor-facing list of
     * 15 refunds now costs 2 queries instead of 16. The scoping is identical
     * — the constraint closure is shared, never duplicated.
     *
     * @param  EloquentCollection<int, Refund>  $refunds
     * @return EloquentCollection<int, Refund>
     */
    public function loadVendorItemsForCollection(
        EloquentCollection $refunds,
        int $vendorId,
        int $tenantId,
    ): EloquentCollection {
        return $refunds->load($this->vendorItemsRelation($vendorId, $tenantId));
    }

    /**
     * The vendor-owned `items` eager-load spec, constrained by the same
     * `order_items.vendor_id` (with legacy `products.vendor_id` fallback) hop
     * that {@see whereOwnedByVendor()} uses.
     *
     * @return array<string, \Closure>
     */
    protected function vendorItemsRelation(int $vendorId, int $tenantId): array
    {
        return [
            // Resolves the product snapshot (`product_id`/`product_name`/
            // `variant_name`/`sku`) that `RefundResource` reads off each line,
            // so a refund row names the goods instead of rendering "#4711".
            // Nested under the constrained `items` below, so it widens no
            // scope: only the vendor's own lines are ever loaded, and only
            // their order items are reached.
            'items.orderItem',
            'items' => function ($query) use ($vendorId, $tenantId): void {
                $query->whereIn('order_item_id', function ($sub) use ($vendorId, $tenantId): void {
                    $sub->select('order_items.id')
                        ->from('order_items')
                        ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
                        ->where(function ($vendorMatch) use ($vendorId): void {
                            $vendorMatch->where('order_items.vendor_id', $vendorId)
                                ->orWhere(function ($legacy) use ($vendorId): void {
                                    $legacy->whereNull('order_items.vendor_id')
                                        ->where('products.vendor_id', $vendorId);
                                });
                        })
                        ->where('order_items.tenant_id', $tenantId);
                });
            }];
    }

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->forUser($userId, $tenantId)
            ->filter(array_intersect_key($filters, array_flip(['orderId', 'paymentId', 'status'])));
        $term = trim($filters['search'] ?? '');
        if ($term !== '') {
            $query->where(fn ($refund) => $refund->whereLike('reason', "%{$term}%")
                ->orWhereHas('order', fn ($order) => $order->where('tenant_id', $tenantId)
                    ->where('user_id', $userId)->whereLike('order_number', "%{$term}%")));
        }

        return $query->latest()->orderByDesc('id')->paginate(ApiPagination::limit($perPage));
    }

    public function loadTenantDetails(Refund $refund): Refund
    {
        return $refund->load([
            'items' => $this->itemsForOrder((int) $refund->tenant_id, (int) $refund->order_id),
            'items.orderItem',
            'statusHistory' => fn ($history) => $history->where('tenant_id', $refund->tenant_id),
        ]);
    }

    public function loadOrderItems(int $tenantId, int $orderId, array $refunds): array
    {
        return (new EloquentCollection($refunds))
            ->load(['items' => $this->itemsForOrder($tenantId, $orderId)])
            ->all();
    }

    // Refund items carry only foreign keys. Constrain both sides of the link
    // so a line from a different order cannot be attached to this receipt.
    private function itemsForOrder(int $tenantId, int $orderId): \Closure
    {
        return static fn ($items) => $items->whereHas('orderItem', static fn ($item) => $item
            ->where('tenant_id', $tenantId)
            ->where('order_id', $orderId));
    }

    public function findForUser(int $userId, int $tenantId, int $refundId): ?Refund
    {
        $refund = $this->forUser($userId, $tenantId)->find($refundId);

        return $refund?->load(['items' => $this->itemsForOrder($tenantId, (int) $refund->order_id)]);
    }

    private function forUser(int $userId, int $tenantId): Builder
    {
        return Refund::where('tenant_id', $tenantId)
            ->whereHas('order', fn (Builder $order) => $order->where('tenant_id', $tenantId)->where('user_id', $userId))
            ->with([
                'order' => fn ($order) => $order->where('tenant_id', $tenantId)->where('user_id', $userId)
                    ->select('id', 'invoice_id', 'order_number'),
                'order.invoice' => fn ($invoice) => $invoice->where('tenant_id', $tenantId)->where('user_id', $userId)
                    ->select('id', 'invoice_number'),
                'command' => fn ($command) => $command->where('tenant_id', $tenantId)->select('id', 'order_id', 'source_type'),
                'creditNote' => fn ($note) => $note->where('tenant_id', $tenantId)->select('id', 'refund_id', 'invoice_id', 'credit_note_number'),
                'predecessor' => fn ($refund) => $refund->where('tenant_id', $tenantId)->select('id', 'order_id'),
                'replacement' => fn ($refund) => $refund->where('tenant_id', $tenantId)->select('id', 'order_id', 'retry_of_refund_id'),
                'currency:id,code',
                'giftCardAllocations.credit.giftCard',
                'giftCardAllocations.redemption',
            ]);
    }

    /**
     * Sum of refunds that reserve headroom against a payment: in-flight
     * (pending, manual_pending) + completed (succeeded) + FAILED legs whose
     * non-execution is not yet verified (BE-4 — a provider "failed" report
     * can precede the money actually moving). bcmath-accumulated so callers
     * never touch a float; returns '0.00' when nothing reserves.
     */
    public function reservedHeadroom(int $tenantId, int $paymentId): string
    {
        $amounts = Refund::query()->where('tenant_id', $tenantId)->where('payment_id', $paymentId)
            ->holdsHeadroom()
            ->pluck('amount');

        $total = '0.00';

        foreach ($amounts as $amount) {
            $total = bcadd($total, (string) $amount, 2);
        }

        return $total;
    }

    /**
     * Sum of refunds that reserve headroom against an ORDER (not a payment):
     * in-flight (pending, manual_pending) + completed (succeeded) rows whose
     * refunds.order_id is this order.
     *
     * 079-multi-vendor-checkout: one invoice payment is shared by N sibling
     * orders, so payment-level headroom alone would let one order draw on
     * money its siblings paid. This is the per-order ceiling's reservation
     * side — orders.grand_total minus this value is what the order itself
     * can still release. bcmath-accumulated; returns '0.00' when nothing
     * reserves.
     */
    public function hasHeadroomReservingForOrder(int $tenantId, int $orderId): bool
    {
        return Refund::where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->holdsHeadroom()->lockForUpdate()->first(['id']) !== null;
    }

    public function reservedForOrder(int $tenantId, int $orderId): string
    {
        $amounts = Refund::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->holdsHeadroom()
            ->pluck('amount');

        $total = '0.00';

        foreach ($amounts as $amount) {
            $total = bcadd($total, (string) $amount, 2);
        }

        return $total;
    }

    public function settledTotalForOrder(int $tenantId, int $orderId): string
    {
        $amounts = Refund::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->where('status', RefundStatus::SUCCEEDED)->pluck('amount');

        return $amounts->reduce(static fn (string $sum, $amount): string => bcadd($sum, (string) $amount, 2), '0.00');
    }

    public function agedDispatchesNeedingReview(int $tenantId, DateTimeInterface $cutoff): EloquentCollection
    {
        return Refund::query()->where('tenant_id', $tenantId)->where('status', RefundStatus::PENDING)
            ->where(fn (Builder $query) => $query->where('dispatch_started_at', '<=', $cutoff)
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull('dispatch_started_at')
                    ->whereNotNull('provider_refund_id')->where('created_at', '<=', $cutoff)))
            ->whereNotExists(fn ($case) => $case->selectRaw('1')->from('refund_reconciliation_cases')
                ->whereColumn('refund_reconciliation_cases.refund_id', 'refunds.id')
                ->whereColumn('refund_reconciliation_cases.tenant_id', 'refunds.tenant_id')
                ->where('refund_reconciliation_cases.kind', ReconciliationKind::REFUND_DISPATCH_UNKNOWN->value))
            ->orderByRaw('COALESCE(dispatch_started_at, created_at)')->orderBy('id')->limit(50)->get();
    }

    public function findPendingByPayment(int $tenantId, int $paymentId, string $providerRefundId): ?Refund
    {
        $matches = Refund::query()->where('tenant_id', $tenantId)->where('payment_id', $paymentId)
            ->where('status', RefundStatus::PENDING)->where('provider_refund_id', $providerRefundId)->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * BE-4: the single FAILED leg on a payment whose provider reference
     * matches and that has NO replacement leg. A late provider success for
     * such a leg is adopted automatically (FAILED → SUCCEEDED). Two or more
     * matches, or a replaced leg, return null — that stays a reconciliation
     * conflict for a human.
     */
    public function findLateSuccessCandidateByPayment(int $tenantId, int $paymentId, string $providerRefundId): ?Refund
    {
        $matches = Refund::query()->where('tenant_id', $tenantId)->where('payment_id', $paymentId)
            ->where('status', RefundStatus::FAILED)
            ->whereDoesntHave('replacement')
            ->where('provider_refund_id', $providerRefundId)->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }
}
