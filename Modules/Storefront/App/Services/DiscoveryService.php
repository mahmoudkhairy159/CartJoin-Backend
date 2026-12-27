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
use Modules\Storefront\App\Contracts\DiscoveryRepositoryInterface;
use Modules\Storefront\App\Contracts\DiscoveryServiceInterface;
use Modules\Storefront\App\Enums\DiscoveryStatus;
use Modules\Storefront\App\Jobs\ReconcileDiscovery;
use Modules\Storefront\App\Models\DiscoveryOffer;
use Modules\Storefront\App\Models\DiscoveryStore;
use Modules\Storefront\App\Support\DiscoveryOrigin;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Modules\Tenant\App\Contracts\TenantDomainServiceInterface;

final class DiscoveryService implements DiscoveryServiceInterface
{
    public function __construct(
        private DiscoveryRepositoryInterface $repo,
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
        $offers = $this->repo->workspaceOffers($tenantId, $vendorId, $page, $perPage);
        $names = $this->repo->productNames($tenantId, $offers->pluck('product_id')->all());
        $data = [];
        foreach ($offers as $offer) {
            $data[] = [...$offer->toArray(), 'name' => $names[$offer->product_id] ?? []];
        }
        $pagination = ApiPagination::metadata($offers);
        if ($vendorId !== null) {
            return ['opted_in' => $this->repo->vendorOptedIn($tenantId, $vendorId), 'offers' => $data, 'pagination' => $pagination];
        }

        return ['store' => $this->repo->workspaceStore($tenantId), 'offers' => $data, 'pagination' => $pagination];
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
            $row = $this->repo->lockPublication($tenantId, null, create: true);
            $url = isset($input['storefront_url']) ? rtrim($input['storefront_url'], '/') : $row->storefront_url;
            if ($input['opted_in'] && ! $url) {
                throw ValidationException::withMessages(['storefront_url' => __('storefront::app.discovery.invalid-url')]);
            }
            // A renewed merchant opt-in on a rejected store re-opens review even when the origin is unchanged.
            $renewed = (bool) $input['opted_in'] && (int) $row->status === DiscoveryStatus::REJECTED->value;
            $changed = $url !== $row->storefront_url || (! $row->opted_in && $input['opted_in']) || $renewed;
            $this->repo->savePublication($row, ['opted_in' => (int) $input['opted_in'], 'storefront_url' => $url,
                'revision' => (int) $row->revision + (($changed || (bool) $row->opted_in !== (bool) $input['opted_in']) ? 1 : 0),
                ...($changed ? ['status' => DiscoveryStatus::PENDING->value, 'review_notes' => null, 'reviewed_by' => null, 'reviewed_at' => null] : [])]);
            if ($changed || ! $input['opted_in']) {
                $this->repo->withdrawPayloads($tenantId);
            }
        });

        return $this->workspace($tenantId);
    }

    public function optInOffer(int $tenantId, int $productId, bool $optIn): array
    {
        abort_unless($this->repo->product($tenantId, $productId), 404);
        DB::transaction(function () use ($tenantId, $productId, $optIn): void {
            $row = $this->repo->lockPublication($tenantId, $productId, create: true);
            $renewed = $optIn && (int) $row->status === DiscoveryStatus::REJECTED->value;
            if ((bool) $row->opted_in === $optIn && ! $renewed) {
                return;
            }

            $changes = ['opted_in' => (int) $optIn, 'public_payload' => null, 'revision' => (int) $row->revision + 1];
            if ($optIn) {
                $changes += ['status' => DiscoveryStatus::PENDING->value, 'review_notes' => null, 'reviewed_by' => null, 'reviewed_at' => null, 'approved_source_hash' => null];
            }
            $this->repo->savePublication($row, $changes);
        });

        return $this->workspace($tenantId);
    }

    public function vendorConsent(int $tenantId, int $vendorId, bool $optIn): array
    {
        DB::transaction(function () use ($tenantId, $vendorId, $optIn): void {
            $this->assertApprovedVendor($tenantId, $vendorId);
            $this->repo->recordVendorConsent($tenantId, $vendorId, $optIn);
            if (! $optIn) {
                $this->repo->withdrawPayloads($tenantId, $vendorId);
            }
        });

        return $this->workspace($tenantId, $vendorId);
    }

    public function review(int $tenantId, ?int $productId, bool $approved, string $notes, int $adminId, int $revision, ?string $sourceHash = null): array
    {
        $tenant = $this->repo->discoveryTenants([$tenantId])->get($tenantId) ?? abort(404);

        return $this->context->run($tenant, Surface::CONSOLE, Origin::UNIT_OF_WORK, function () use ($tenantId, $productId, $approved, $notes, $adminId, $revision, $sourceHash): array {
            DB::transaction(function () use ($tenantId, $productId, $approved, $notes, $adminId, $revision, $sourceHash): void {
                $row = $this->repo->lockPublication($tenantId, $productId) ?? abort(404);
                abort_unless(! $approved || $row->opted_in, 404);
                abort_unless((int) $row->revision === $revision, 409);
                if ($productId !== null) {
                    abort_unless($sourceHash !== null && hash_equals((string) $this->repo->sourceHash($tenantId, $productId, true), $sourceHash), 409);
                }
                $decision = $approved ? DiscoveryStatus::APPROVED : DiscoveryStatus::REJECTED;
                $this->repo->savePublication($row, ['status' => $decision->value, 'revision' => $revision + 1, 'review_notes' => $notes, 'reviewed_by' => $adminId, 'reviewed_at' => now(),
                    ...($productId !== null ? ['public_payload' => null, 'approved_source_hash' => $approved ? $sourceHash : null] : [])]);
                $this->repo->reviewReceipt($tenantId, $productId, $decision->value, $notes, $adminId, $sourceHash);
                if ($productId === null && ! $approved) {
                    $this->repo->withdrawPayloads($tenantId);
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
        foreach ($this->repo->reconciliationIds($tenantId) as $offerId) {
            DB::transaction(function () use ($tenantId, $offerId): void {
                $offer = $this->repo->lockApprovedOffer($tenantId, (int) $offerId);
                if ($offer === null) {
                    return;
                }
                $payload = $this->publicOffer($tenantId, $offer);
                $this->repo->savePublication($offer, [
                    'public_payload' => $payload, 'synced_at' => now(),
                    'sync_error' => $payload === null ? 'not_eligible' : null,
                ]);
            }, 3);
        }
    }

    public function purchases(int $userId, int $page, int $perPage = 20): array
    {
        $rows = $this->repo->purchases($userId, $page, $perPage);
        $tenantIds = collect($rows->items())->pluck('tenant_id')->unique()->values()->all();
        $names = $this->repo->storeNames($tenantIds);
        $origins = $this->purchaseOrigins($tenantIds);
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
        return $this->purchaseOrigins([$tenantId])[$tenantId] ?? null;
    }

    /**
     * @param  list<int>  $tenantIds
     * @return array<int, string|null>
     */
    private function purchaseOrigins(array $tenantIds): array
    {
        $canonical = array_filter(array_map($this->validatedPurchaseOrigin(...), $this->domains->canonicalUrls($tenantIds)));
        $missing = array_values(array_diff($tenantIds, array_keys($canonical)));
        if ($missing === []) {
            return $canonical;
        }

        return $canonical + array_map($this->validatedPurchaseOrigin(...), $this->repo->approvedPurchaseOrigins($missing));
    }

    private function candidateTenants(Collection $candidates): Collection
    {
        return $this->repo->discoveryTenants($candidates->pluck('tenant_id')->unique()->all());
    }

    private function eligibleStore(int $tenantId): ?DiscoveryStore
    {
        $store = $this->repo->approvedStore($tenantId);
        if (! $store || ! $store->storefront_url || ! DiscoveryOrigin::allows($store->storefront_url)
            || ! $this->commerce->storefrontOpen($tenantId) || $this->repo->tenantInMaintenance($tenantId)
            || ! $this->entitlements->canStartSales($tenantId)) {
            return null;
        }

        return $store;
    }

    private function publicOffer(int $tenantId, DiscoveryOffer $offer): ?array
    {
        $productId = (int) $offer->product_id;
        $store = $this->eligibleStore($tenantId);
        if (! $store) {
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
        if ($product->vendor_id && (! $this->commerce->canSellVendor($tenantId, (int) $product->vendor_id)
            || ! $this->repo->vendorOptedIn($tenantId, (int) $product->vendor_id))) {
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

        $approved = $this->repo->approvedCandidates($tenantId, $candidates->pluck('id')->all());
        if ($approved->isEmpty()) {
            return [];
        }

        $products = $this->repo->publishedStockedProducts($tenantId, $approved->pluck('product_id')->all());
        $snapshots = $this->repo->sourceSnapshots($approved);
        $vendorIds = $products->pluck('vendor_id')->filter()->unique()->all();
        $consentingVendors = $this->repo->consentingVendorIds($tenantId, $vendorIds)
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
