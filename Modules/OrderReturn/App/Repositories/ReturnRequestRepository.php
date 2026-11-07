<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Models\ReturnRequest;

/**
 * Every tenant/vendor/user scoping rule for returns lives here, so adopting a
 * global tenant scope later is a change to this file rather than a hunt
 * through controllers (per CLAUDE.md's tenant-isolation guidance).
 */
class ReturnRequestRepository extends CustomBaseRepository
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
            ->paginate($perPage);
    }

    public function findById(int $id, int $tenantId): ?ReturnRequest
    {
        return ReturnRequest::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->with(['order:id,order_number', 'user:id,name'])
            ->first();
    }

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return ReturnRequest::where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->filter($filters)
            ->latest()
            ->paginate($perPage);
    }

    public function findForUser(int $userId, int $tenantId, int $id): ?ReturnRequest
    {
        return ReturnRequest::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->first();
    }

    /**
     * Vendor ownership: return_requests → return_items → order_items →
     * products, matched on products.vendor_id.
     *
     * Expressed as whereIn(subquery) rather than a JOIN for the same reason
     * RefundRepository does: `return_requests`, `order_items` and `products`
     * all carry `tenant_id`, so a real join makes that column ambiguous the
     * moment ReturnRequestFilter's own `tenantId` filter is applied on top.
     */
    public function whereOwnedByVendor(int $vendorId, int $tenantId): Builder
    {
        return ReturnRequest::where('tenant_id', $tenantId)
            ->whereIn('id', function ($query) use ($vendorId, $tenantId): void {
                $query->select('return_items.return_request_id')
                    ->from('return_items')
                    ->join('order_items', 'order_items.id', '=', 'return_items.order_item_id')
                    ->join('products', 'products.id', '=', 'order_items.product_id')
                    ->where('products.vendor_id', $vendorId)
                    ->where('order_items.tenant_id', $tenantId);
            });
    }

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->whereOwnedByVendor($vendorId, $tenantId)
            // Resolves the Vendor ReturnRequestResource's `order` embed so the
            // list shows an order NUMBER instead of "#123". A belongsTo, so it
            // costs one query for the whole page, not one per row.
            ->with('order')
            ->filter($filters)
            ->latest()
            ->paginate($perPage);
    }

    public function findForVendor(int $vendorId, int $tenantId, int $id): ?ReturnRequest
    {
        return $this->whereOwnedByVendor($vendorId, $tenantId)
            ->with('order')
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
        return $return->load(['items' => function ($query) use ($vendorId, $tenantId): void {
            $query->whereIn('order_item_id', function ($sub) use ($vendorId, $tenantId): void {
                $sub->select('order_items.id')
                    ->from('order_items')
                    ->join('products', 'products.id', '=', 'order_items.product_id')
                    ->where('products.vendor_id', $vendorId)
                    ->where('order_items.tenant_id', $tenantId);
            });
            // The purchase snapshot behind each line (product_id,
            // product_name, variant_name, sku). Nested under the CONSTRAINED
            // `items` above, so it only ever resolves lines this vendor owns —
            // it widens no scope. One extra query for the whole set.
        }, 'items.orderItem', 'shipments']);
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
            ->paginate($perPage);
    }

    public function findGlobal(int $id): ?ReturnRequest
    {
        return ReturnRequest::where('id', $id)->first();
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

    /**
     * Units of an order line already claimed by returns that are still alive.
     *
     * A rejected return releases its units back (REQ-053-009) — a customer
     * whose request was turned down is not barred from ever asking again.
     */
    public function returnedQuantityForOrderItem(int $tenantId, int $orderItemId, ?int $excludeReturnId = null): int
    {
        $query = ReturnRequest::where('tenant_id', $tenantId)
            ->where('status', '!=', ReturnStatus::REJECTED)
            ->join('return_items', 'return_items.return_request_id', '=', 'return_requests.id')
            ->where('return_items.order_item_id', $orderItemId);

        if ($excludeReturnId !== null) {
            $query->where('return_requests.id', '!=', $excludeReturnId);
        }

        return (int) $query->sum('return_items.quantity_requested');
    }
}
