<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Storefront\App\Contracts\DiscoveryRepositoryInterface;
use Modules\Storefront\App\Enums\DiscoveryStatus;
use Modules\Storefront\App\Models\DiscoveryOffer;
use Modules\Storefront\App\Models\DiscoveryStore;
use Modules\Tenant\App\Models\Tenant;
use Prettus\Repository\Eloquent\BaseRepository;

final class DiscoveryRepository extends BaseRepository implements DiscoveryRepositoryInterface
{
    private const SOURCE_FIELDS = ['id', 'vendor_id', 'slug', 'image', 'status', 'published_at', 'review_revision'];

    public function model(): string
    {
        return DiscoveryOffer::class;
    }

    private function stores(int $tenantId): Builder
    {
        return DiscoveryStore::query()->where('tenant_id', $tenantId);
    }

    private function offers(int $tenantId, ?int $vendorId = null): Builder
    {
        return DiscoveryOffer::query()->where('tenant_id', $tenantId)
            ->when($vendorId !== null, fn (Builder $offers) => $offers->whereIn('product_id',
                DB::table('products')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->select('id')));
    }

    public function product(int $tenantId, int $id): ?Product
    {
        return Product::query()->where('tenant_id', $tenantId)->find($id);
    }

    public function catalog(int $tenantId, string $search, int $page, int $perPage): LengthAwarePaginator
    {
        return Product::query()->where('tenant_id', $tenantId)->when($search !== '', fn ($q) => $q->whereHas('translations', fn ($t) => $t->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->with(['translations' => $this->selectBilingualProductNames(...)])->orderByDesc('id')->paginate($perPage, ['id'], 'page', $page);
    }

    public function productNames(int $tenantId, array $productIds): array
    {
        return Product::query()->where('tenant_id', $tenantId)->whereKey($productIds)
            ->with(['translations' => $this->selectBilingualProductNames(...)])->get(['id'])
            ->mapWithKeys(fn (Product $product) => [$product->getKey() => $product->translations->pluck('name', 'locale')->all()])->all();
    }

    private function selectBilingualProductNames($translations): void
    {
        $translations->whereIn('locale', ['en', 'ar'])->select('product_id', 'locale', 'name');
    }

    public function publishedProduct(int $tenantId, int $id): ?Product
    {
        return Product::query()->where('tenant_id', $tenantId)->published()->with('translations')->find($id);
    }

    public function publishedStockedProducts(int $tenantId, array $productIds): Collection
    {
        return Product::query()->where('tenant_id', $tenantId)->whereKey($productIds)->published()
            ->whereHas('variants', fn (Builder $variants) => $variants->where('product_variants.tenant_id', $tenantId)->matchingShopOptions(['inStock' => true]))
            ->with('translations:product_id,locale,name,slug')->get(['id', 'slug', 'vendor_id', 'image', 'image_variants'])->keyBy('id');
    }

    public function availableVariant(int $tenantId, int $productId): ?ProductVariant
    {
        return ProductVariant::query()->where('tenant_id', $tenantId)->where('product_id', $productId)
            ->matchingShopOptions(['inStock' => true])->orderBy('price')->orderBy('id')->first();
    }

    private function vendorConsents(int $tenantId): \Illuminate\Database\Query\Builder
    {
        return DB::table('discovery_vendor_consents')->where('tenant_id', $tenantId);
    }

    public function approvedVendor(int $tenantId, int $vendorId): bool
    {
        return DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->where('status', 2)->exists();
    }

    public function sourceHash(int $tenantId, int $productId, bool $lock = false): ?string
    {
        $product = DB::table('products')->where('tenant_id', $tenantId)->where('id', $productId)->select(self::SOURCE_FIELDS)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (! $product) {
            return null;
        }
        $names = DB::table('product_translations')->where('product_id', $productId)->whereIn('locale', ['en', 'ar'])->orderBy('locale')->get(['locale', 'name']);
        $variants = DB::table('product_variants')->where('tenant_id', $tenantId)->where('product_id', $productId)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get(['id', 'price', 'is_active']);

        return $this->hashSource($product, $names, $variants);
    }

    private function hashSource(object $product, Collection $names, Collection $variants): string
    {
        return hash('sha256', json_encode([$product, $names, $variants], JSON_THROW_ON_ERROR));
    }

    /** The input pairs come from the authorized review page or bounded public candidate scan. */
    public function sourceSnapshots(Collection $offers): array
    {
        if ($offers->isEmpty()) {
            return [];
        }

        $productIds = $offers->pluck('product_id')->unique()->values();
        $tenantIds = $offers->pluck('tenant_id')->unique()->values();
        $products = DB::table('products')->whereIn('id', $productIds)->whereIn('tenant_id', $tenantIds)
            ->get([...self::SOURCE_FIELDS, 'tenant_id'])->keyBy('id');
        $names = DB::table('product_translations')->whereIn('product_id', $products->keys())
            ->whereIn('locale', ['en', 'ar'])->orderBy('locale')->get(['product_id', 'locale', 'name'])->groupBy('product_id');
        $variants = DB::table('product_variants')->whereIn('product_id', $products->keys())->whereIn('tenant_id', $tenantIds)
            ->orderBy('id')->get(['id', 'price', 'is_active', 'tenant_id', 'product_id'])->groupBy('product_id');

        return $offers->mapWithKeys(function ($offer) use ($products, $names, $variants): array {
            $product = $products->get($offer->product_id);
            if (! $product || (int) $product->tenant_id !== (int) $offer->tenant_id) {
                return [];
            }

            $productNames = $names->get($product->id, collect());
            $sourceNames = $productNames->map(fn ($row) => (object) ['locale' => $row->locale, 'name' => $row->name]);
            $sourceVariants = $variants->get($product->id, collect())->where('tenant_id', $product->tenant_id)->values()
                ->map(fn ($row) => (object) ['id' => $row->id, 'price' => $row->price, 'is_active' => $row->is_active]);
            $sourceProduct = clone $product;
            unset($sourceProduct->tenant_id);

            return [$offer->id => ['hash' => $this->hashSource($sourceProduct, $sourceNames, $sourceVariants), 'name' => $productNames->pluck('name', 'locale')->all()]];
        })->all();
    }

    public function reviewReceipt(int $tenantId, ?int $productId, int $status, string $notes, int $adminId, ?string $sourceHash): void
    {
        DB::table('discovery_reviews')->insert(['tenant_id' => $tenantId, 'product_id' => $productId, 'status' => $status, 'notes' => $notes, 'reviewed_by' => $adminId, 'source_hash' => $sourceHash, 'created_at' => now()]);
    }

    public function reconcileTargets(): Collection
    {
        // Only the public projection is cleared across inactive tenants. Private commerce is untouched.
        DB::table('discovery_offers')->whereIn('tenant_id', DB::table('tenants')->where('is_active', 0)->select('id'))
            ->where(fn ($offers) => $offers->whereNotNull('public_payload')->orWhereNull('sync_error')->orWhere('sync_error', '<>', 'tenant_inactive'))
            ->update(['public_payload' => null, 'sync_error' => 'tenant_inactive', 'synced_at' => now()]);

        return DB::table('discovery_stores')->where('opted_in', 1)->where('status', DiscoveryStatus::APPROVED->value)
            ->whereIn('tenant_id', DB::table('tenants')->where('is_active', 1)->select('id'))->pluck('tenant_id');
    }

    /** Deliberate public-index boundary: only approved opt-in records become candidates. */
    public function candidates(int $after, int $limit): Collection
    {
        return DB::table('discovery_offers')->where('status', 2)->where('opted_in', 1)->where('id', '>', $after)->orderBy('id')->limit($limit)
            ->get(['id', 'tenant_id', 'product_id', 'public_payload']);
    }

    /** Cross-tenant discovery only reads candidate publication IDs until the scoped eligibility check. */
    public function storeCandidates(int $after, int $limit): Collection
    {
        return DB::table('discovery_stores')
            ->where('status', DiscoveryStatus::APPROVED->value)->where('opted_in', 1)
            ->where('id', '>', $after)->orderBy('id')->limit($limit)->get(['id', 'tenant_id']);
    }

    /** Authenticated owner-only projection; signup origin is deliberately absent. */
    public function purchases(int $userId, int $page, int $perPage): LengthAwarePaginator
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
            ->orderByDesc('o.id')->paginate($perPage, ['*'], 'page', $page);
    }

    public function storeName(int $tenantId): array
    {
        return $this->storeNames([$tenantId])[$tenantId] ?? [];
    }

    public function storeNames(array $tenantIds): array
    {
        return $this->bilingualNames('tenant_translations', 'tenant_id', $tenantIds);
    }

    public function approvedPurchaseOrigins(array $tenantIds): array
    {
        if ($tenantIds === []) {
            return [];
        }

        return DB::table('discovery_stores')->whereIn('tenant_id', $tenantIds)
            ->where('status', DiscoveryStatus::APPROVED->value)->whereNotNull('reviewed_by')->whereNotNull('reviewed_at')
            ->pluck('storefront_url', 'tenant_id')->all();
    }

    public function vendorName(int $vendorId): array
    {
        return $this->vendorNames([$vendorId])[$vendorId] ?? [];
    }

    public function vendorNames(array $vendorIds): array
    {
        return $this->bilingualNames('vendor_translations', 'vendor_id', $vendorIds);
    }

    private function bilingualNames(string $table, string $foreignKey, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table($table)->whereIn($foreignKey, $ids)->whereIn('locale', ['en', 'ar'])
            ->get([$foreignKey, 'locale', 'name'])->groupBy($foreignKey)
            ->map(fn (Collection $names) => $names->pluck('name', 'locale')->all())->all();
    }

    public function tenantInMaintenance(int $tenantId): bool
    {
        return DB::table('storefront_settings')->where('tenant_id', $tenantId)->where('maintenance_mode', 1)->exists();
    }

    public function reviewQueue(int $page, int $perPage): array
    {
        // This method is reachable only behind the platform review permission.
        $offers = DB::table('discovery_offers')->select('id', 'tenant_id', 'product_id', 'opted_in', 'status', 'revision', 'review_notes', 'synced_at', 'sync_error')->orderBy('status')->orderBy('id')->paginate($perPage, ['*'], 'page', $page);
        $stores = DB::table('discovery_stores')->orderBy('status')->orderBy('id')
            ->paginate($perPage, ['id', 'tenant_id', 'opted_in', 'status', 'revision', 'storefront_url', 'review_notes'], 'page', $page);
        $snapshots = $this->sourceSnapshots(collect($offers->items()));
        $storeNames = $this->storeNames(collect([...$offers->items(), ...$stores->items()])->pluck('tenant_id')->unique()->all());
        foreach ($offers as $offer) {
            $offer->source_hash = $snapshots[$offer->id]['hash'] ?? null;
            $offer->name = $snapshots[$offer->id]['name'] ?? [];
            $offer->store = $storeNames[$offer->tenant_id] ?? [];
        }
        foreach ($stores as $store) {
            $store->name = $storeNames[$store->tenant_id] ?? [];
        }

        $longerCollection = $stores->total() >= $offers->total() ? $stores : $offers;

        return ['stores' => $stores->items(), 'offers' => $offers->items(), 'pagination' => ApiPagination::metadata($longerCollection)];
    }

    public function workspaceOffers(int $tenantId, ?int $vendorId, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->offers($tenantId, $vendorId)
            ->select('product_id', 'opted_in', 'status', 'revision', 'review_notes', 'synced_at', 'sync_error')
            ->orderBy('id')->paginate($perPage, ['*'], 'page', $page);
    }

    public function workspaceStore(int $tenantId): ?DiscoveryStore
    {
        return $this->stores($tenantId)->first(['opted_in', 'status', 'revision', 'storefront_url', 'review_notes']);
    }

    public function vendorOptedIn(int $tenantId, int $vendorId): bool
    {
        return $this->vendorConsents($tenantId)->where('vendor_id', $vendorId)->where('opted_in', 1)->exists();
    }

    public function consentingVendorIds(int $tenantId, array $vendorIds): Collection
    {
        return $vendorIds === [] ? collect() : $this->vendorConsents($tenantId)->whereIn('vendor_id', $vendorIds)
            ->where('opted_in', 1)->pluck('vendor_id')->map(fn ($id) => (int) $id);
    }

    public function recordVendorConsent(int $tenantId, int $vendorId, bool $optIn): void
    {
        DB::table('discovery_vendor_consents')->upsert([[
            'tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'opted_in' => (int) $optIn,
            'created_at' => now(), 'updated_at' => now(),
        ]], ['tenant_id', 'vendor_id'], ['opted_in', 'updated_at']);
    }

    public function withdrawPayloads(int $tenantId, ?int $vendorId = null): void
    {
        $this->offers($tenantId, $vendorId)->update(['public_payload' => null]);
    }

    public function lockPublication(int $tenantId, ?int $productId, bool $create = false): DiscoveryStore|DiscoveryOffer|null
    {
        $identity = ['tenant_id' => $tenantId];
        $query = $productId === null ? $this->stores($tenantId) : $this->offers($tenantId);
        if ($productId !== null) {
            $identity['product_id'] = $productId;
        }
        $query->lockForUpdate();
        if (! $create) {
            return $query->where($identity)->first();
        }
        $row = $query->firstOrCreate($identity);
        if (! $row->exists) {
            throw new \RuntimeException(class_basename($row).' creation was rejected.');
        }

        return $row;
    }

    public function savePublication(DiscoveryStore|DiscoveryOffer $row, array $changes): void
    {
        if (! $row->forceFill($changes)->save()) {
            throw new \RuntimeException(class_basename($row).' changes were rejected.');
        }
    }

    public function discoveryTenants(array $tenantIds): Collection
    {
        // Central reads resolve explicit candidates. Eligibility is checked inside each tenant context.
        return $tenantIds === [] ? collect() : Tenant::withoutGlobalScopes()->whereKey($tenantIds)->get()->keyBy('id');
    }

    public function approvedStore(int $tenantId): ?DiscoveryStore
    {
        return $this->stores($tenantId)->where('opted_in', 1)->where('status', DiscoveryStatus::APPROVED->value)->first();
    }

    private function approvedOffers(int $tenantId): Builder
    {
        return $this->offers($tenantId)->where('opted_in', 1)->where('status', DiscoveryStatus::APPROVED->value);
    }

    public function approvedCandidates(int $tenantId, array $offerIds): Collection
    {
        return $this->approvedOffers($tenantId)->whereKey($offerIds)->whereNotNull('approved_source_hash')
            ->get(['id', 'tenant_id', 'product_id', 'approved_source_hash']);
    }

    public function reconciliationIds(int $tenantId): iterable
    {
        return $this->approvedOffers($tenantId)->select('id')->lazyById(100)->pluck('id');
    }

    public function lockApprovedOffer(int $tenantId, int $offerId): ?DiscoveryOffer
    {
        return $this->approvedOffers($tenantId)->lockForUpdate()->find($offerId);
    }
}
