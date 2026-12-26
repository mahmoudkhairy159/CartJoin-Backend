<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\OrderReturn\App\Contracts\ReturnRequestRepositoryInterface;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Filters\VendorReturnRequestFilter;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Vendor\App\Enums\TenantVendorStatus;

/**
 * Every tenant/vendor/user scoping rule for returns lives here, so adopting a
 * global tenant scope later is a change to this file rather than a hunt
 * through controllers (per CLAUDE.md's tenant-isolation guidance).
 */
class ReturnRequestRepository extends CustomBaseRepository implements ReturnRequestRepositoryInterface
{
    public function model(): string
    {
        return ReturnRequest::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): ReturnRequest
    {
        return parent::createOne($data);
    }

    /**
     * $id is intentionally untyped — BaseRepository::update(array, $id)
     * declares it untyped and PHP forbids a child adding a type a concrete
     * parent left off.
     */
    /**
     * BaseRepository::updateOne() returns a bool (false when the write
     * failed), not the model — returning it straight through from a method
     * typed `: ReturnRequest` raised
     * "Return value must be of type ReturnRequest, false returned" and turned
     * every update into a 500. The row is re-read and returned; a failed
     * write raises instead of silently reporting success.
     */
    public function update(array $data, $id): ReturnRequest
    {
        if (parent::updateOne($data, (int) $id) === false) {
            throw new \RuntimeException('Failed to update ReturnRequest ['.$id.'].');
        }

        return ReturnRequest::findOrFail((int) $id);
    }

    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return ReturnRequest::where('tenant_id', $tenantId)
            ->with(['order:id,order_number', 'user:id,name'])
            ->filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findById(int $id, int $tenantId): ?ReturnRequest
    {
        return ReturnRequest::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->with(['order:id,order_number', 'user:id,name', 'exchangeOrder'])
            ->first();
    }

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return ReturnRequest::where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findForUser(int $userId, int $tenantId, int $id): ?ReturnRequest
    {
        return ReturnRequest::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->with('exchangeOrder')
            ->first();
    }

    public function whereOwnedByVendor(int $vendorId, int $tenantId): Builder
    {
        return ReturnRequest::where('tenant_id', $tenantId)
            ->whereExists(fn (QueryBuilder $workspace) => $workspace->selectRaw('1')->from('tenant_vendors')
                ->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
                ->where('status', TenantVendorStatus::APPROVED->value))
            ->whereExists(function (QueryBuilder $order) use ($vendorId, $tenantId): void {
                $order->selectRaw('1')->from('orders')
                    ->whereColumn('orders.id', 'return_requests.order_id')
                    ->where('orders.tenant_id', $tenantId)
                    ->where('orders.vendor_id', $vendorId);
            })
            ->whereExists(function (QueryBuilder $items) use ($vendorId, $tenantId): void {
                $items->selectRaw('1')->from('return_items')
                    ->join('order_items', 'order_items.id', '=', 'return_items.order_item_id')
                    ->whereColumn('return_items.return_request_id', 'return_requests.id')
                    ->whereColumn('order_items.order_id', 'return_requests.order_id')
                    ->where('order_items.tenant_id', $tenantId)
                    ->where('order_items.vendor_id', $vendorId);
            })
            ->whereNotExists(function (QueryBuilder $items) use ($vendorId, $tenantId): void {
                $items->selectRaw('1')->from('return_items')
                    ->leftJoin('order_items', 'order_items.id', '=', 'return_items.order_item_id')
                    ->whereColumn('return_items.return_request_id', 'return_requests.id')
                    ->where(fn (QueryBuilder $line) => $line->whereNull('order_items.id')
                        ->orWhereColumn('order_items.order_id', '<>', 'return_requests.order_id')
                        ->orWhere('order_items.tenant_id', '<>', $tenantId)
                        ->orWhereNull('order_items.vendor_id')->orWhere('order_items.vendor_id', '<>', $vendorId));
            });
    }

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->whereOwnedByVendor($vendorId, $tenantId)
            // Resolves the Vendor ReturnRequestResource's `order` embed so the
            // list shows an order NUMBER instead of "#123". A belongsTo, so it
            // costs one query for the whole page, not one per row.
            ->with('order')
            ->filter(Arr::only($filters, ['search', 'status', 'orderId', 'dateRange']), VendorReturnRequestFilter::class)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findForVendor(int $vendorId, int $tenantId, int $id): ?ReturnRequest
    {
        return $this->whereOwnedByVendor($vendorId, $tenantId)
            ->with(['order', 'exchangeOrder' => fn ($query) => $query->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)])
            ->where('id', $id)
            ->first();
    }

    /**
     * Load ONLY the lines this vendor owns.
     *
     * Passing the ownership check earns visibility of the vendor's own lines
     * on a multi-vendor return — not of a competitor's quantities and
     * inspection notes.
     */
    public function loadVendorItems(ReturnRequest $return, int $vendorId, int $tenantId): ReturnRequest
    {
        return $return->load(['items' => fn ($query) => $query->whereIn(
            'order_item_id',
            ReturnItemRepository::frozenOrderLines((int) $return->order_id, $vendorId, $tenantId),
        ), 'items.orderItem', 'shipments']);
    }

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        // Platform-admin surface only — deliberately unscoped by tenant.
        //
        // Display-only enrichment: the admin list previously shipped bare id
        // columns, forcing the UI to render `#order_id`/`#tenant_id`. The
        // admin resource reads tenant/order/vendor/currency/customer off the
        // loaded `order`, so every relation its toArray() touches must be
        // eager-loaded here (translatable relations loaded whole — never
        // column-projected) to enrich the rows without an N+1.
        return ReturnRequest::filter($filters)
            ->with([
                // Astrotomic translations are loaded explicitly — on a list,
                // the translatable name accessors would otherwise issue one
                // lazy query per row per model.
                'tenant.translations',
                'order',
                'order.vendor.translations',
                'order.currency.translations',
                'order.user',
            ])
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findGlobal(int $id): ?ReturnRequest
    {
        // Only platform oversight includes payment, refund and actor context.
        return ReturnRequest::query()
            ->with([
                'tenant.translations',
                'items.orderItem',
                'shipments',
                'statusHistory.changedBy',
                'order.vendor.translations',
                'order.currency.translations',
                'order.user',
                'order.payments',
                'order.invoice',
                'invoice.payments',
                'exchangeOrder',
                'approvedBy',
                'refunds',
                'receipts',
            ])
            ->withCount(['items', 'shipments', 'statusHistory'])
            ->find($id);
    }

    public function loadTenantDetails(ReturnRequest $return, bool $withReceipts = false, bool $withExchange = false): ReturnRequest
    {
        $relations = ['items.orderItem', 'shipments', 'statusHistory'];
        if ($withReceipts) {
            $relations[] = 'receipts';
        }
        if ($withExchange) {
            $relations[] = 'exchangeOrder';
        }

        return $return->load($relations);
    }

    public function loadCustomerDetails(ReturnRequest $return, bool $withOrderItem): ReturnRequest
    {
        return $return->load([$withOrderItem ? 'items.orderItem' : 'items', 'shipments']);
    }

    /**
     * The highest sequence already issued for a tenant in a given month,
     * used to build the next return_number.
     */
    public function countForTenantMonth(int $tenantId, string $yearMonth): int
    {
        return ReturnRequest::where('tenant_id', $tenantId)
            ->where('return_number', 'like', '%-RTN-'.$yearMonth.'-%')
            ->count();
    }

    public function orderHasUnsettledRefund(ReturnRequest $return): bool
    {
        return DB::table('refunds')->where('tenant_id', $return->tenant_id)->where('order_id', $return->order_id)
            ->whereIn('status', [RefundStatus::PENDING->value, RefundStatus::MANUAL_PENDING->value])->exists();
    }

    /**
     * Units of an order line already claimed by returns that are still alive.
     *
     * A rejected return releases its units back (REQ-053-009) — a customer
     * whose request was turned down is not barred from ever asking again.
     */
    public function returnedQuantityForOrderItem(int $tenantId, int $orderItemId, ?int $excludeReturnId = null): int
    {
        $query = ReturnRequest::where('tenant_id', $tenantId)
            ->whereNotIn('status', [ReturnStatus::REJECTED, ReturnStatus::CANCELLED, ReturnStatus::EXPIRED])
            ->join('return_items', 'return_items.return_request_id', '=', 'return_requests.id')
            ->where('return_items.order_item_id', $orderItemId);

        if ($excludeReturnId !== null) {
            $query->where('return_requests.id', '!=', $excludeReturnId);
        }

        return (int) $query->selectRaw(
            'COALESCE(SUM(CASE WHEN return_requests.status IN (?, ?) THEN return_items.quantity_requested ELSE return_items.quantity_received END), 0) AS claimed_quantity',
            [ReturnStatus::PENDING->value, ReturnStatus::APPROVED->value],
        )->value('claimed_quantity');
    }

    public function hasOpenReturnForLines(int $tenantId, int $orderId, array $lineIds): bool
    {
        return ReturnRequest::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->whereIn('status', [ReturnStatus::PENDING, ReturnStatus::APPROVED, ReturnStatus::RECEIVED, ReturnStatus::RESTOCKED])
            ->whereHas('items', fn ($query) => $query->whereIn('order_item_id', $lineIds)
                ->where(function ($quantity): void {
                    $quantity->where('quantity_received', '>', 0)->orWhereHas('returnRequest', fn ($request) => $request
                        ->whereIn('status', [ReturnStatus::PENDING, ReturnStatus::APPROVED]));
                }))
            ->exists();
    }

    public function reconciledRefundExists(int $tenantId, int $orderId, int $commandId): bool
    {
        return ReturnRequest::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->where('reconciled_refund_command_id', $commandId)->exists();
    }
}
