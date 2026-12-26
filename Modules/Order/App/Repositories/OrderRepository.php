<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\OrderRepositoryInterface;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;
use Modules\Tenant\App\Models\Tenant;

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
