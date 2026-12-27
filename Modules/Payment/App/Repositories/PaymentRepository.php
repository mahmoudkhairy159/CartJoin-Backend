<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Enums\ShippingStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentRepositoryInterface;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Repositories\Queries\OrderPaymentQuery;
use Modules\Tenant\App\Models\Tenant;

class PaymentRepository extends CustomBaseRepository implements PaymentRepositoryInterface
{
    /**
     * Prefer the newest capture or refund over a later unsuccessful attempt.
     * Restrict the aggregate and the outer lookup to the same workspace.
     *
     * @param  list<int>  $invoiceIds
     * @return array<int, Payment>
     */
    public function checkoutPayments(int $tenantId, array $invoiceIds, array $columns = ['*']): array
    {
        if ($invoiceIds === []) {
            return [];
        }

        $selected = Payment::query()->where('tenant_id', $tenantId)->whereIn('invoice_id', $invoiceIds)
            ->groupBy('invoice_id')
            ->selectRaw('COALESCE(MAX(CASE WHEN status IN (?, ?, ?) THEN id END), MAX(id))', [
                PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
            ]);

        return Payment::query()->where('tenant_id', $tenantId)->whereIn('id', $selected)
            ->get($columns)->keyBy('invoice_id')->all();
    }

    public function latestForFulfillment(Order $order, bool $lock = true): ?Payment
    {
        return Payment::query()->where('tenant_id', $order->tenant_id)
            ->where(function ($query) use ($order): void {
                $query->where(fn ($legacy) => $legacy->where('order_id', $order->id)->whereNull('invoice_id'));
                if ($order->invoice_id !== null) {
                    $query->orWhere(fn ($invoice) => $invoice->where('invoice_id', $order->invoice_id)->whereNull('order_id'));
                }
            })->orderByDesc('id')->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    /** COD dispatch and cancellation must agree with the balance calculated at checkout. */
    public function expectedFulfillmentAmount(Order $order, Payment $payment): string
    {
        $orders = Order::query()->where('tenant_id', $order->tenant_id);
        if ($payment->invoice_id === null) {
            $orders->whereKey($order->id);
        } else {
            $orders->where('invoice_id', $order->invoice_id)
                ->where('status', '!=', OrderStatusCode::CANCELLED->value);
        }

        return OrderPaymentQuery::tenderTotals($orders)->externalDue();
    }

    public function invoiceHasPhysicalRelease(int $tenantId, int $invoiceId): bool
    {
        return $this->physicalReleaseOrders($tenantId)->where('invoice_id', $invoiceId)->exists();
    }

    /** @return list<int> */
    public function invoiceIdsWithPhysicalRelease(int $tenantId, array $invoiceIds): array
    {
        return $this->physicalReleaseOrders($tenantId)->whereIn('invoice_id', $invoiceIds)
            ->distinct()->pluck('invoice_id')->map(static fn ($id): int => (int) $id)->all();
    }

    private function physicalReleaseOrders(int $tenantId): Builder
    {
        return Order::where('tenant_id', $tenantId)
            ->where(function ($query): void {
                $query->whereIn('status', [OrderStatusCode::SHIPPED->value, OrderStatusCode::DELIVERED->value,
                    OrderStatusCode::REFUND_REQUESTED->value, OrderStatusCode::REFUNDED->value])
                    ->orWhereIn('shipping_status', [ShippingStatusCode::SHIPPED->value, ShippingStatusCode::DELIVERED->value, ShippingStatusCode::RETURNED->value])
                    ->orWhereNotNull('internal_tenders_committed_at')
                    ->orWhereExists(function ($history): void {
                        $history->selectRaw('1')->from('order_status_history')
                            ->whereColumn('order_status_history.order_id', 'orders.id')
                            ->whereColumn('order_status_history.tenant_id', 'orders.tenant_id')
                            ->whereIn('to_status', ['shipped', 'delivered']);
                    })
                    ->orWhereExists(function ($receipt): void {
                        $receipt->selectRaw('1')->from('order_fulfillment_receipts')
                            ->whereColumn('order_fulfillment_receipts.order_id', 'orders.id')
                            ->whereColumn('order_fulfillment_receipts.tenant_id', 'orders.tenant_id')
                            ->whereIn('target_status', [OrderStatusCode::SHIPPED->value, OrderStatusCode::DELIVERED->value]);
                    });
            });
    }

    public function model(): string
    {
        return Payment::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Payment::where('tenant_id', $tenantId)
            ->with(['currency:id,code,symbol', 'currency.translations'])
            ->filter($filters);

        if ($this->selectOrderAmount($query, $filters)) {
            $query->with('invoice:id,invoice_number,grand_total');
        }

        return $query->latest()->orderByDesc('payments.id')->paginate(ApiPagination::limit($perPage));
    }

    public function findById(int $id, int $tenantId): Payment
    {
        return Payment::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->firstOrFail();
    }

    /**
     * Platform-admin show. `PaymentService::getPaymentGlobal()` is a pure
     * passthrough, so EVERY eager-load for the detail screen belongs here.
     *
     * Notes on the selects:
     * - `tenant.translations` / `currency.translations` are mandatory:
     *   `tenants.name` and `currencies.name` are Astrotomic TRANSLATED
     *   attributes with no column of their own, so a bare `tenant:id,code` /
     *   `currency:id,code,symbol` yields a null name (never add `name` to
     *   those selects — the column does not exist and the query throws).
     * - `paymentIntent` is column-listed on purpose — `client_secret_reference`
     *   and `metadata` are secrets and must never leave the server.
     * - `confirmedBy` is an unconstrained MorphTo and therefore cannot take a
     *   column list (the target table is unknown until the row is read).
     * - the `refunds` select MUST include `payment_id` or Eloquent cannot
     *   match the loaded rows back to their parent.
     */
    public function findByIdGlobal(int $id): Payment
    {
        return Payment::query()
            ->with([
                'tenant:id,code',
                'tenant.translations',
                'order:id,order_number,user_id,status,payment_status,grand_total,vendor_id',
                'invoice:id,invoice_number,status,grand_total',
                'currency:id,code,symbol',
                'currency.translations',
                'paymentIntent:id,provider,provider_intent_id,status,amount,currency_id,expires_at',
                'confirmedBy',
                'refunds' => fn ($query) => $query
                    ->select(['id', 'payment_id', 'status', 'amount', 'currency_id', 'created_at'])
                    ->orderByDesc('id'),
            ])
            ->withCount('refunds')
            ->findOrFail($id);
    }

    public function findByIdGlobalForUpdate(int $id): Payment
    {
        $payment = Payment::whereKey($id)->firstOrFail(['tenant_id']);
        $this->lockTenant((int) $payment->tenant_id);

        return Payment::where('tenant_id', $payment->tenant_id)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        // Platform-admin surface only — deliberately unscoped by tenant.
        // Narrow with the `tenantId` filter when a single tenant is wanted.
        // `order` (number + owner id) and `currency` ride along so the list
        // renders without N+1 lookups; the resource embeds them conditionally.
        // `currency.translations` is eager-loaded because PaymentResource emits
        // `currency.name`, which is an Astrotomic TRANSLATED attribute — there
        // is no `currencies.name` column, so without the translations the field
        // was always null on the wire (and the admin UI fell back to an id).
        $query = Payment::query()
            ->with([
                'order:id,order_number,user_id',
                'invoice:id,invoice_number,grand_total',
                'currency:id,code,symbol',
                'currency.translations',
            ])
            ->filter($filters);

        $this->selectOrderAmount($query, $filters);

        return $query->latest()->orderByDesc('payments.id')->paginate(ApiPagination::limit($perPage));
    }

    private function selectOrderAmount(Builder $query, array $filters): bool
    {
        $orderId = filter_var($filters['orderId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($orderId === false) {
            return false;
        }

        OrderPaymentQuery::selectAmount($query, $orderId);

        return true;
    }

    public function create(array $data): Payment
    {
        return parent::createOne($data) ?: throw new \RuntimeException('Unable to create the payment.');
    }

    /**
     * $id is intentionally untyped — BaseRepository::update(array $attributes, $id)
     * declares it without a type, and PHP's LSP override rules forbid a child
     * class from adding a parameter type a concrete parent left untyped
     * (unlike interfaces, this is a hard fatal error, not a lint warning).
     */
    public function update(array $data, $id): Payment
    {
        // See PaymentIntentRepository::update() — CustomBaseRepository::
        // updateOne() returns a BOOL, not the model, so returning it directly
        // was a guaranteed TypeError on every call. Re-read through the same
        // tenant predicate updateOne applies rather than an unscoped lookup.
        if (! parent::updateOne($data, (int) $id)) {
            throw new \RuntimeException("Failed to update payment [{$id}].");
        }

        return $this->applyTenantPredicate($this->model->newQuery())->findOrFail((int) $id);
    }

    public function findByIdForUser(int $id, int $userId, bool $forUpdate = false): Payment
    {
        return Payment::with(['invoice.orders', 'order', 'currency'])
            ->where('id', $id)
            ->where('tenant_id', (int) app(TenantContextInterface::class)->id())
            ->when($forUpdate, fn (Builder $query) => $query->lockForUpdate())
            ->where(fn (Builder $query) => $this->scopeOwnedByUser($query, $userId))
            ->firstOrFail();
    }

    public function findByProviderTransactionId(string $provider, string $providerTransactionId): ?Payment
    {
        return Payment::where('provider', $provider)
            ->where('provider_transaction_id', $providerTransactionId)
            ->first();
    }

    public function listForUser(int $tenantId, int $userId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return Payment::with(['invoice.orders', 'order', 'currency'])
            ->where('tenant_id', $tenantId)
            ->where(fn (Builder $query) => $this->scopeOwnedByUser($query, $userId))
            ->filter($filters)
            ->latest()
            ->orderByDesc('payments.id')
            ->paginate(ApiPagination::limit($perPage));
    }

    /**
     * Buyer ownership predicate. A payment row carries no user_id of its
     * own; the customer identity lives on the target — the single order for
     * a legacy order-level payment, or the umbrella invoice for a
     * checkout-originated (invoice-level, `order_id` null) payment
     * (079-multi-vendor-checkout). Both paths are accepted so the buyer can
     * see and upload proof for either shape. Always wrap in an outer
     * `where()` group — the two branches are OR-ed.
     */
    protected function scopeOwnedByUser(Builder $query, int $userId): Builder
    {
        return $query
            ->whereHas('order', fn (Builder $order) => $order->where('user_id', $userId))
            ->orWhereHas('invoice', fn (Builder $invoice) => $invoice->where('user_id', $userId));
    }

    public function lockTenant(int $tenantId): void
    {
        Tenant::withoutActiveScope()->whereKey($tenantId)->lockForUpdate()->firstOrFail(['id']);
    }

    public function saveChanges(Payment $record, array $changes): void
    {
        if (! $record->forceFill($changes)->save()) {
            throw new \RuntimeException('Payment changes were not persisted.');
        }
    }
}
