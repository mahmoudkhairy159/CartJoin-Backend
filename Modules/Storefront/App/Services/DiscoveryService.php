<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Support\ApiPagination;
use App\Support\CatalogSearchText;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Enums\ShippingStatusCode;
use Modules\Product\App\Models\Product;
use Modules\Storefront\App\Contracts\DiscoveryServiceInterface;
use Modules\Storefront\App\Enums\DiscoveryStatus;
use Modules\Storefront\App\Jobs\ReconcileDiscovery;
use Modules\Storefront\App\Models\DiscoveryStore;
use Modules\Storefront\App\Repositories\DiscoveryRepository;
use Modules\Storefront\App\Support\DiscoveryOrigin;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Modules\Tenant\App\Contracts\TenantDomainServiceInterface;
use Modules\Tenant\App\Models\Tenant;

final class DiscoveryService implements DiscoveryServiceInterface
{
    public function __construct(
        private DiscoveryRepository $repo,
        private TenantContextInterface $context,
        private EntitlementServiceInterface $entitlements,
        private CommercePolicyInterface $commerce,
        private TenantDomainServiceInterface $domains,
    ) {}

    public function browse(int $after = 0, int $perPage = 24, string $keyword = ''): array
    {
        $rows = $this->repo->candidates($after, $perPage + 1);
        $candidates = $rows->take($perPage)->whereNotNull('public_payload');
        $tenants = $this->candidateTenants($candidates);
        $storeNames = $this->repo->storeNames($tenants->keys()->all());
        $payloads = [];
        foreach ($candidates->groupBy('tenant_id') as $tenantId => $tenantRows) {
            $tenant = $tenants->get($tenantId);
            if ($tenant) {
                $payloads += $this->context->run($tenant, Surface::CONSOLE, Origin::UNIT_OF_WORK,
                    fn () => $this->publicOffersForTenant((int) $tenantId, $tenantRows, $storeNames[$tenantId] ?? []));
            }
        }

        $offers = [];
        foreach ($candidates as $row) {
            $current = $payloads[$row->id] ?? null;
            $saved = json_decode($row->public_payload, true);
            if ($current === null || ! is_array($saved) || $this->canonicalPayload($current['payload']) !== $this->canonicalPayload($saved)) {
                continue;
            }

            $payload = $current['payload'];
            if ($this->matchesKeyword($keyword, array_merge(array_values($payload['name']), array_values($payload['store']), array_values($payload['seller'] ?? [])))) {
                $offers[] = ['reference' => (string) $row->id, ...$payload, 'image' => $current['product']->image_url,
                    'image_variants' => $current['product']->imageVariantUrls()];
            }
        }

        return ['offers' => $offers, 'next_cursor' => $rows->count() > $perPage ? (int) $rows->get($perPage - 1)->id : null];
    }

    public function browseStores(int $after = 0, int $perPage = 24, string $keyword = ''): array
    {
        $rows = $this->repo->storeCandidates($after, $perPage + 1);
        $candidates = $rows->take($perPage);
        $tenants = $this->candidateTenants($candidates);
        $storeNames = $this->repo->storeNames($tenants->keys()->all());
        $stores = [];
        foreach ($candidates as $row) {
            $tenantId = (int) $row->tenant_id;
            $tenant = $tenants->get($tenantId);
            $names = array_filter($storeNames[$tenantId] ?? [], static fn ($name): bool => is_string($name) && trim($name) !== '');
            if (! $tenant || $names === [] || ! $this->matchesKeyword($keyword, $names)) {
                continue;
            }

            $entry = $this->context->run($tenant, Surface::CONSOLE, Origin::UNIT_OF_WORK, function () use ($tenantId, $row, $names): ?array {
                $store = $this->eligibleStore($tenantId);
                if (! $store || (int) $store->getKey() !== (int) $row->id) {
                    return null;
                }

                return ['reference' => (string) $store->getKey(), 'name' => $names, 'shop_url' => rtrim($store->storefront_url, '/')];
            });
            if ($entry !== null) {
                $stores[] = $entry;
            }
        }

        return ['stores' => $stores, 'next_cursor' => $rows->count() > $perPage ? (int) $rows->get($perPage - 1)->id : null];
    }

    private function matchesKeyword(string $keyword, array $names): bool
    {
        $keyword = trim(CatalogSearchText::normalize($keyword));
        if ($keyword === '') {
            return true;
        }

        $names = CatalogSearchText::normalize(implode(' ', $names));
        foreach (preg_split('/\s+/u', $keyword, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (! str_contains($names, $word)) {
                return false;
            }
        }

        return true;
    }

    public function assertApprovedVendor(int $tenantId, int $vendorId): void
    {
        abort_unless($this->repo->approvedVendor($tenantId, $vendorId), 404);
    }

    public function workspace(int $tenantId, ?int $vendorId = null, int $page = 1, int $perPage = 20): array
    {
        if ($vendorId !== null) {
            $this->assertApprovedVendor($tenantId, $vendorId);
        }
        $offers = $this->repo->offers($tenantId)->when($vendorId !== null, fn ($q) => $q->whereIn('product_id', DB::table('products')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->select('id')))
            ->select('product_id', 'opted_in', 'status', 'revision', 'review_notes', 'synced_at', 'sync_error')->orderBy('id')->paginate($perPage, ['*'], 'page', $page);
        $names = $this->repo->productNames($tenantId, $offers->pluck('product_id')->all());
        $data = [];
        foreach ($offers as $offer) {
            $data[] = [...$offer->toArray(), 'name' => $names[$offer->product_id] ?? []];
        }
        $pagination = ApiPagination::metadata($offers);
        if ($vendorId !== null) {
            return ['opted_in' => (bool) $this->repo->vendorConsents($tenantId)->where('vendor_id', $vendorId)->value('opted_in'), 'offers' => $data, 'pagination' => $pagination];
        }

        return ['store' => $this->repo->stores($tenantId)->first(['opted_in', 'status', 'revision', 'storefront_url', 'review_notes']), 'offers' => $data, 'pagination' => $pagination];
    }

    public function catalog(int $tenantId, string $search, int $page, int $perPage = 20): array
    {
        $products = $this->repo->catalog($tenantId, mb_substr($search, 0, 100), $page, $perPage);
        $data = [];
        foreach ($products as $product) {
            $data[] = ['id' => $product->id, 'name' => $product->translations->whereIn('locale', ['en', 'ar'])->pluck('name', 'locale')->all()];
        }

        return ['data' => $data, 'pagination' => ApiPagination::metadata($products)];
    }

    public function optInStore(int $tenantId, array $input): array
    {
        DB::transaction(function () use ($tenantId, $input): void {
            $row = $this->repo->stores($tenantId)->lockForUpdate()->firstOrCreate(['tenant_id' => $tenantId]);
            $url = isset($input['storefront_url']) ? rtrim($input['storefront_url'], '/') : $row->storefront_url;
            if ($input['opted_in'] && ! $url) {
                throw ValidationException::withMessages(['storefront_url' => __('storefront::app.discovery.invalid-url')]);
            }
            // A renewed merchant opt-in on a rejected store re-opens review even when the origin is unchanged.
            $renewed = (bool) $input['opted_in'] && (int) $row->status === DiscoveryStatus::REJECTED->value;
            $changed = $url !== $row->storefront_url || (! $row->opted_in && $input['opted_in']) || $renewed;
            $row->forceFill(['opted_in' => (int) $input['opted_in'], 'storefront_url' => $url,
                'revision' => (int) $row->revision + (($changed || (bool) $row->opted_in !== (bool) $input['opted_in']) ? 1 : 0),
                ...($changed ? ['status' => DiscoveryStatus::PENDING->value, 'review_notes' => null, 'reviewed_by' => null, 'reviewed_at' => null] : [])])->save();
            if ($changed || ! $input['opted_in']) {
                $this->repo->offers($tenantId)->update(['public_payload' => null]);
            }
        });

        return $this->workspace($tenantId);
    }

    public function optInOffer(int $tenantId, int $productId, bool $optIn): array
    {
        abort_unless($this->repo->product($tenantId, $productId), 404);
        DB::transaction(function () use ($tenantId, $productId, $optIn): void {
            $row = $this->repo->offers($tenantId)->lockForUpdate()->firstOrCreate(['tenant_id' => $tenantId, 'product_id' => $productId]);
            $renewed = $optIn && (int) $row->status === DiscoveryStatus::REJECTED->value;
            if ((bool) $row->opted_in === $optIn && ! $renewed) {
                return;
            }

            $changes = ['opted_in' => (int) $optIn, 'public_payload' => null, 'revision' => (int) $row->revision + 1];
            if ($optIn) {
                $changes += ['status' => DiscoveryStatus::PENDING->value, 'review_notes' => null, 'reviewed_by' => null, 'reviewed_at' => null, 'approved_source_hash' => null];
            }
            $row->forceFill($changes)->save();
        });

        return $this->workspace($tenantId);
    }

    public function vendorConsent(int $tenantId, int $vendorId, bool $optIn): array
    {
        $this->assertApprovedVendor($tenantId, $vendorId);
        $this->repo->vendorConsents($tenantId)->updateOrInsert(['tenant_id' => $tenantId, 'vendor_id' => $vendorId], ['opted_in' => (int) $optIn, 'updated_at' => now(), 'created_at' => now()]);
        if (! $optIn) {
            $this->repo->offers($tenantId)->whereIn('product_id', DB::table('products')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->select('id'))->update(['public_payload' => null]);
        }

        return $this->workspace($tenantId, $vendorId);
    }

    public function review(int $tenantId, ?int $productId, bool $approved, string $notes, int $adminId, int $revision, ?string $sourceHash = null): array
    {
        abort_unless(Tenant::withoutGlobalScopes()->whereKey($tenantId)->exists(), 404);

        return $this->inTenant($tenantId, function () use ($tenantId, $productId, $approved, $notes, $adminId, $revision, $sourceHash): array {
            DB::transaction(function () use ($tenantId, $productId, $approved, $notes, $adminId, $revision, $sourceHash): void {
                $query = $productId === null ? $this->repo->stores($tenantId) : $this->repo->offers($tenantId)->where('product_id', $productId);
                $row = $query->lockForUpdate()->first();
                abort_unless($row && (! $approved || $row->opted_in), 404);
                abort_unless((int) $row->revision === $revision, 409);
                if ($productId !== null) {
                    abort_unless($sourceHash !== null && hash_equals((string) $this->repo->sourceHash($tenantId, $productId, true), $sourceHash), 409);
                }
                $row->forceFill(['status' => $approved ? 2 : 3, 'revision' => $revision + 1, 'review_notes' => $notes, 'reviewed_by' => $adminId, 'reviewed_at' => now(),
                    ...($productId !== null ? ['public_payload' => null, 'approved_source_hash' => $approved ? $sourceHash : null] : [])])->save();
                $this->repo->reviewReceipt($tenantId, $productId, $approved ? 2 : 3, $notes, $adminId, $sourceHash);
                if ($productId === null && ! $approved) {
                    $this->repo->offers($tenantId)->update(['public_payload' => null]);
                }
            });

            return $this->workspace($tenantId);
        });
    }

    public function reviewQueue(int $page = 1, int $perPage = 20): array
    {
        return $this->repo->reviewQueue($page, $perPage);
    }

    public function queueReconciliation(): void
    {
        foreach ($this->repo->reconcileTargets() as $tenantId) {
            ReconcileDiscovery::dispatch((int) $tenantId);
        }
    }

    public function reconcile(int $tenantId): void
    {
        $this->repo->offers($tenantId)->where('opted_in', 1)->where('status', DiscoveryStatus::APPROVED->value)->chunkById(100, function ($rows) use ($tenantId): void {
            foreach ($rows as $row) {
                DB::transaction(function () use ($tenantId, $row): void {
                    $locked = $this->repo->offers($tenantId)->whereKey($row->id)->lockForUpdate()->first();
                    if ($locked) {
                        $payload = $this->publicOffer($tenantId, (int) $locked->product_id);
                        $locked->forceFill(['public_payload' => $payload, 'synced_at' => now(), 'sync_error' => $payload === null ? 'not_eligible' : null])->save();
                    }
                }, 3);
            }
        });
    }

    public function purchases(int $userId, int $page, int $perPage = 20): array
    {
        $rows = $this->repo->purchases($userId, $page, $perPage);
        $tenantIds = collect($rows->items())->pluck('tenant_id')->unique()->all();
        $names = $this->repo->storeNames($tenantIds);
        $origins = array_map($this->validatedPurchaseOrigin(...), $this->repo->approvedPurchaseOrigins($tenantIds));
        foreach ($tenantIds as $tenantId) {
            $canonical = $this->validatedPurchaseOrigin($this->domains->canonicalUrl((int) $tenantId));
            if ($canonical !== null) {
                $origins[$tenantId] = $canonical;
            }
        }
        $data = [];
        foreach ($rows as $row) {
            $tenantId = (int) $row->tenant_id;
            $origin = $origins[$tenantId] ?? null;
            $data[] = ['reference' => $row->order_number, 'store' => $names[$tenantId] ?? [],
                ...($origin !== null ? [
                    'storefront_origin' => $origin,
                    'invoice_id' => $row->owned_invoice_id === null ? null : (int) $row->owned_invoice_id,
                ] : []),
                'status' => OrderStatusCode::tryFrom((int) $row->status)?->name,
                'payment_status' => PaymentStatusCode::tryFrom((int) $row->payment_status)?->name,
                'shipping_status' => ShippingStatusCode::tryFrom((int) $row->shipping_status)?->name,
                'total' => bcadd((string) $row->payable_total, '0', 2), 'currency' => $row->currency, 'placed_at' => $row->placed_at];
        }

        return ['data' => $data, 'pagination' => ApiPagination::metadata($rows)];
    }

    private function validatedPurchaseOrigin(?string $origin): ?string
    {
        // Purchase servicing can continue when a store pauses new sales. An
        // owner-controlled URL is eligible only after platform moderation.
        if (! is_string($origin) || ! str_starts_with(strtolower($origin), 'https://') || ! DiscoveryOrigin::allows($origin)) {
            return null;
        }

        return rtrim($origin, '/');
    }

    /** Buyer return URLs prefer the verified domain and retain moderated legacy storefronts. */
    public function storefrontOrigin(int $tenantId): ?string
    {
        $canonical = $this->validatedPurchaseOrigin($this->domains->canonicalUrl($tenantId));
        if ($canonical !== null) {
            return $canonical;
        }

        $origins = $this->repo->approvedPurchaseOrigins([$tenantId]);

        return $this->validatedPurchaseOrigin($origins[$tenantId] ?? null);
    }

    private function candidateTenants(Collection $candidates): Collection
    {
        if ($candidates->isEmpty()) {
            return collect();
        }

        return Tenant::withoutGlobalScopes()->whereKey($candidates->pluck('tenant_id')->unique()->all())->get()->keyBy('id');
    }

    private function eligibleStore(int $tenantId): ?DiscoveryStore
    {
        $store = $this->repo->stores($tenantId)->where('opted_in', 1)->where('status', DiscoveryStatus::APPROVED->value)->first();
        if (! $store || ! $store->storefront_url || ! DiscoveryOrigin::allows($store->storefront_url)
            || ! $this->commerce->storefrontOpen($tenantId) || $this->repo->tenantInMaintenance($tenantId)
            || ! $this->entitlements->canStartSales($tenantId)) {
            return null;
        }

        return $store;
    }

    private function publicOffer(int $tenantId, int $productId): ?array
    {
        $store = $this->eligibleStore($tenantId);
        $offer = $this->repo->offers($tenantId)->where('product_id', $productId)->where('opted_in', 1)->where('status', 2)->first();
        if (! $store || ! $offer) {
            return null;
        }
        $product = $this->repo->publishedProduct($tenantId, $productId);
        $variant = $product ? $this->repo->availableVariant($tenantId, $productId) : null;
        if (! $product || ! $variant) {
            return null;
        }
        if (! $offer->approved_source_hash || ! hash_equals($offer->approved_source_hash, (string) $this->repo->sourceHash($tenantId, $productId))) {
            return null;
        }
        if ($product->vendor_id && (! $this->commerce->canSellVendor($tenantId, (int) $product->vendor_id) || ! $this->repo->vendorConsents($tenantId)->where('vendor_id', $product->vendor_id)->where('opted_in', 1)->exists())) {
            return null;
        }

        return $this->offerPayload($product, $tenantId, $store->storefront_url, $this->repo->storeName($tenantId),
            $product->vendor_id ? $this->repo->vendorName((int) $product->vendor_id) : null);
    }

    private function publicOffersForTenant(int $tenantId, Collection $candidates, array $storeName): array
    {
        $store = $this->eligibleStore($tenantId);
        if (! $store) {
            return [];
        }

        $approved = $this->repo->offers($tenantId)->whereIn('id', $candidates->pluck('id'))
            ->where('opted_in', 1)->where('status', DiscoveryStatus::APPROVED->value)
            ->whereNotNull('approved_source_hash')->get(['id', 'tenant_id', 'product_id', 'approved_source_hash']);
        if ($approved->isEmpty()) {
            return [];
        }

        $products = $this->repo->publishedStockedProducts($tenantId, $approved->pluck('product_id')->all());
        $snapshots = $this->repo->sourceSnapshots($approved);
        $vendorIds = $products->pluck('vendor_id')->filter()->unique()->all();
        $consentingVendors = $vendorIds === [] ? [] : $this->repo->vendorConsents($tenantId)->whereIn('vendor_id', $vendorIds)
            ->where('opted_in', 1)->pluck('vendor_id')->map(fn ($vendorId) => (int) $vendorId)
            ->filter(fn (int $vendorId) => $this->commerce->canSellVendor($tenantId, $vendorId))->all();
        $vendorNames = $this->repo->vendorNames($consentingVendors);

        $payloads = [];
        foreach ($approved as $offer) {
            $product = $products->get($offer->product_id);
            if (! $product || ! hash_equals($offer->approved_source_hash, $snapshots[$offer->id]['hash'] ?? '')
                || ($product->vendor_id && ! in_array((int) $product->vendor_id, $consentingVendors, true))) {
                continue;
            }
            $seller = $product->vendor_id ? ($vendorNames[$product->vendor_id] ?? []) : null;
            $payload = $this->offerPayload($product, $tenantId, $store->storefront_url, $storeName, $seller);
            if ($payload !== null) {
                $payloads[$offer->id] = ['payload' => $payload, 'product' => $product];
            }
        }

        return $payloads;
    }

    private function offerPayload(Product $product, int $tenantId, string $shopUrl, array $storeName, ?array $sellerName): ?array
    {
        $name = $product->translations->whereIn('locale', ['en', 'ar'])->pluck('name', 'locale')->all();
        $slugs = $product->translations->whereIn('locale', ['en', 'ar'])->pluck('slug', 'locale')->filter();
        $slug = $product->getRawOriginal('slug') ?: ($slugs['en'] ?? $slugs['ar'] ?? null);
        if ($slug === null) {
            return null;
        }

        return ['name' => $name, 'store' => $storeName, 'seller' => $sellerName,
            'seller_reference' => $product->vendor_id === null ? null : hash_hmac('sha256', "discovery-seller:{$tenantId}:{$product->vendor_id}", (string) config('app.key')),
            'image' => $product->image, 'image_variants' => $product->storedImageVariants(), 'shop_url' => $shopUrl,
            'product_path' => '/product/'.rawurlencode($slug)];
    }

    private function inTenant(int $tenantId, callable $callback): mixed
    {
        $tenant = Tenant::withoutGlobalScopes()->find($tenantId);
        if (! $tenant) {
            return null;
        }

        return $this->context->run($tenant, Surface::CONSOLE, Origin::UNIT_OF_WORK, $callback);
    }

    /** Native JSON storage may reorder object keys; values and scalar types remain strict. */
    private function canonicalPayload(array $payload): array
    {
        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $payload[$key] = $this->canonicalPayload($value);
            }
        }
        ksort($payload);

        return $payload;
    }
}
