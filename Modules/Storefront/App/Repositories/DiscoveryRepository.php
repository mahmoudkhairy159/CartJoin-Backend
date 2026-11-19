<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Storefront\App\Enums\DiscoveryStatus;
use Modules\Storefront\App\Models\DiscoveryOffer;
use Modules\Storefront\App\Models\DiscoveryStore;
use Prettus\Repository\Eloquent\BaseRepository;

final class DiscoveryRepository extends BaseRepository
{
    public function model(): string
    {
        return DiscoveryOffer::class;
    }

    public function stores(int $tenantId): Builder
    {
        return DiscoveryStore::query()->where('tenant_id', $tenantId);
    }

    public function offers(int $tenantId): Builder
    {
        return DiscoveryOffer::query()->where('tenant_id', $tenantId);
    }

    public function product(int $tenantId, int $id): ?Product
    {
        return Product::query()->where('tenant_id', $tenantId)->find($id);
    }

    public function catalog(int $tenantId, string $search, int $page): LengthAwarePaginator
    {
        return Product::query()->where('tenant_id', $tenantId)->when($search !== '', fn ($q) => $q->whereHas('translations', fn ($t) => $t->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->with('translations')->orderByDesc('id')->paginate(20, ['*'], 'page', $page);
    }

    public function publishedProduct(int $tenantId, int $id): ?Product
    {
        return Product::query()->where('tenant_id', $tenantId)->published()->with('translations')->find($id);
    }

    public function availableVariant(int $tenantId, int $productId): ?ProductVariant
    {
        return ProductVariant::query()->where('tenant_id', $tenantId)->where('product_id', $productId)
            ->matchingShopOptions(['inStock' => true])->orderBy('price')->orderBy('id')->first();
    }

    public function vendorConsents(int $tenantId): \Illuminate\Database\Query\Builder
    {
        return DB::table('discovery_vendor_consents')->where('tenant_id', $tenantId);
    }

    public function approvedVendor(int $tenantId, int $vendorId): bool
    {
        return DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->where('status', 2)->exists();
    }

    public function sourceHash(int $tenantId, int $productId, bool $lock = false): ?string
    {
        $product = DB::table('products')->where('tenant_id', $tenantId)->where('id', $productId)->select('id', 'vendor_id', 'slug', 'image', 'status', 'published_at', 'review_revision')->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (! $product) {
            return null;
        }
        $names = DB::table('product_translations')->where('product_id', $productId)->whereIn('locale', ['en', 'ar'])->orderBy('locale')->get(['locale', 'name']);
        $variants = DB::table('product_variants')->where('tenant_id', $tenantId)->where('product_id', $productId)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get(['id', 'price', 'is_active']);

        return hash('sha256', json_encode([$product, $names, $variants], JSON_THROW_ON_ERROR));
    }

    public function reviewReceipt(int $tenantId, ?int $productId, int $status, string $notes, int $adminId, ?string $sourceHash): void
    {
        DB::table('discovery_reviews')->insert(['tenant_id' => $tenantId, 'product_id' => $productId, 'status' => $status, 'notes' => $notes, 'reviewed_by' => $adminId, 'source_hash' => $sourceHash, 'created_at' => now()]);
    }

    public function reconcileTargets(): Collection
    {
        // Only the public projection is cleared across inactive tenants. Private commerce is untouched.
        DB::table('discovery_offers')->whereIn('tenant_id', DB::table('tenants')->where('is_active', 0)->select('id'))
            ->update(['public_payload' => null, 'sync_error' => 'tenant_inactive', 'synced_at' => now()]);

        return DB::table('discovery_stores')->whereIn('tenant_id', DB::table('tenants')->where('is_active', 1)->select('id'))->pluck('tenant_id');
    }

    /** Deliberate public-index boundary: only approved opt-in records become candidates. */
    public function candidates(int $after): Collection
    {
        return DB::table('discovery_offers')->where('status', 2)->where('opted_in', 1)->where('id', '>', $after)->orderBy('id')->limit(25)->get();
    }

    /** Cross-tenant discovery only reads candidate publication IDs until the scoped eligibility check. */
    public function storeCandidates(int $after, int $limit): Collection
    {
        return DB::table('discovery_stores')
            ->where('status', DiscoveryStatus::APPROVED->value)->where('opted_in', 1)
            ->where('id', '>', $after)->orderBy('id')->limit($limit)->get(['id', 'tenant_id']);
    }

    /** Authenticated owner-only projection; signup origin is deliberately absent. */
    public function purchases(int $userId, int $page): LengthAwarePaginator
    {
        return DB::table('orders as o')->leftJoin('currencies as c', 'c.id', '=', 'o.currency_id')
            ->leftJoin('invoices as invoice', function ($join): void {
                $join->on('invoice.id', '=', 'o.invoice_id')->on('invoice.tenant_id', '=', 'o.tenant_id')
                    ->on('invoice.user_id', '=', 'o.user_id');
            })
            ->whereNull('o.replacement_for_return_id')
            ->where('o.user_id', $userId)->where('o.is_guest_checkout', 0)
            ->select(['o.id', 'o.tenant_id', 'o.order_number', 'o.status', 'o.payment_status', 'o.shipping_status',
                'o.payable_total', 'o.placed_at', 'c.code as currency', 'invoice.id as owned_invoice_id'])
            ->orderByDesc('o.id')->paginate(20, ['*'], 'page', $page);
    }

    public function storeName(int $tenantId): array
    {
        return DB::table('tenant_translations')->where('tenant_id', $tenantId)->whereIn('locale', ['en', 'ar'])->pluck('name', 'locale')->all();
    }

    public function vendorName(int $vendorId): array
    {
        return DB::table('vendor_translations')->where('vendor_id', $vendorId)->whereIn('locale', ['en', 'ar'])->pluck('name', 'locale')->all();
    }

    public function activeTenant(int $tenantId): bool
    {
        return DB::table('tenants')->where('id', $tenantId)->where('is_active', 1)->exists()
            && ! DB::table('storefront_settings')->where('tenant_id', $tenantId)->where('maintenance_mode', 1)->exists();
    }

    public function reviewQueue(int $page): array
    {
        // This method is reachable only behind the platform review permission.
        $offers = DB::table('discovery_offers')->select('id', 'tenant_id', 'product_id', 'opted_in', 'status', 'revision', 'review_notes', 'synced_at', 'sync_error')->orderBy('status')->orderBy('id')->paginate(20, ['*'], 'page', $page);
        foreach ($offers as $offer) {
            $offer->source_hash = $this->sourceHash((int) $offer->tenant_id, (int) $offer->product_id);
            $offer->name = DB::table('product_translations')->where('product_id', $offer->product_id)->whereIn('locale', ['en', 'ar'])->pluck('name', 'locale')->all();
            $offer->store = $this->storeName((int) $offer->tenant_id);
        }
        $stores = DB::table('discovery_stores')->orderBy('status')->orderBy('id')->paginate(20, ['*'], 'page', $page);
        foreach ($stores as $store) {
            $store->name = $this->storeName((int) $store->tenant_id);
        }

        return ['stores' => $stores->items(), 'offers' => $offers->items(), 'pagination' => ['current_page' => $page, 'last_page' => max($stores->lastPage(), $offers->lastPage())]];
    }
}
