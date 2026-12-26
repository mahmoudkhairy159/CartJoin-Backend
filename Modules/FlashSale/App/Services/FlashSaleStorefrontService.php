<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use App\Support\ApiPagination;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Modules\Currency\App\Support\CatalogCurrency;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\FlashSale\App\Contracts\FlashSaleStorefrontInterface;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Pricing\App\Contracts\PriceResolverInterface;
use Modules\Pricing\App\DTOs\PriceContext;

final readonly class FlashSaleStorefrontService implements FlashSaleStorefrontInterface
{
    public function __construct(
        private FlashSaleAllocationInterface $allocations,
        private PriceResolverInterface $prices,
    ) {}

    public function listing(int $tenantId, int $currencyId, bool $upcoming, int $perPage): LengthAwarePaginator
    {
        $at = CarbonImmutable::now('UTC');
        $currency = CatalogCurrency::resolve($currencyId);
        $campaigns = FlashSale::query()->where('tenant_id', $tenantId)
            ->when(! $this->allocations->enabledForTenant($tenantId), fn ($query) => $query->whereRaw('1 = 0'))
            ->with('translations')
            ->withCount(['products as public_product_count' => fn ($query) => $this->visibleEnrollments($query, $tenantId)])
            ->with(['products' => fn ($query) => $this->visibleEnrollments($query, $tenantId)
                ->with('variant.product.translations')->orderBy('id')->limit(12)])
            ->when($upcoming,
                fn ($query) => $query->published()->where('starts_at', '>', $at)->whereColumn('ends_at', '>', 'starts_at'),
                fn ($query) => $query->liveAt($at))
            ->orderBy('starts_at')->orderBy('id')->paginate(ApiPagination::limit($perPage));
        $rows = $campaigns->getCollection()->flatMap(fn (FlashSale $sale) => $sale->products);
        $cards = $this->productCards($rows, $tenantId, $currency, $at, $upcoming);

        return $campaigns->through(fn (FlashSale $sale) => $this->withProducts(
            $sale,
            $sale->products->map(fn (FlashSaleProduct $row) => $cards[$row->id])->values()->all(),
            $currency,
            $at,
            (int) $sale->public_product_count,
            1,
            12,
        ));
    }

    public function visibleSale(int $tenantId, string $slug, ?CarbonImmutable $at = null): FlashSale
    {
        abort_unless($this->allocations->enabledForTenant($tenantId), 404);
        $at ??= CarbonImmutable::now('UTC');
        $campaigns = FlashSale::query()->published()->where('tenant_id', $tenantId)->where('ends_at', '>', $at)
            ->whereColumn('ends_at', '>', 'starts_at')
            ->with('translations')->orderBy('starts_at')->orderBy('id');
        $sale = (clone $campaigns)->whereHas('translations', fn ($query) => $query->where('slug', $slug))->first();
        if ($sale === null) {
            abort_unless(ctype_digit($slug), 404);
            $sale = $campaigns->findOrFail($slug);
        }

        return $sale;
    }

    public function detail(int $tenantId, string $slug, int $currencyId, int $page, int $perPage): FlashSale
    {
        $at = CarbonImmutable::now('UTC');
        $sale = $this->visibleSale($tenantId, $slug, $at);
        $currency = CatalogCurrency::resolve($currencyId);
        $rows = $this->visibleEnrollments($sale->products(), $tenantId)
            ->with('variant.product.translations')->orderBy('id')
            ->paginate(ApiPagination::limit($perPage), ['*'], 'products_page', $page);

        return $this->withProducts(
            $sale,
            array_values($this->productCards($rows->getCollection(), $tenantId, $currency, $at, $sale->phase($at) === 'scheduled')),
            $currency,
            $at,
            $rows->total(),
            $page,
            $perPage,
        );
    }

    public function hasSellableProducts(int $tenantId, int $campaignId): bool
    {
        if (! $this->allocations->enabledForTenant($tenantId)) {
            return false;
        }
        $at = CarbonImmutable::now('UTC');
        $currency = CatalogCurrency::resolve(0);
        $query = FlashSaleProduct::query()->where('flash_sale_id', $campaignId)
            ->whereHas('flashSale', fn ($sale) => $sale->where('tenant_id', $tenantId)->liveAt($at));
        $found = false;
        $this->visibleEnrollments($query, $tenantId)->with('variant.product.translations')
            ->chunkById(50, function ($rows) use ($tenantId, $currency, $at, &$found): bool {
                $found = collect($this->productCards($rows, $tenantId, $currency, $at, false))
                    ->contains('available_to_sell', true);

                return ! $found;
            });

        return $found;
    }

    public function forVariants(int $tenantId, int $currencyId, array $variantIds): array
    {
        if ($variantIds === [] || ! $this->allocations->enabledForTenant($tenantId)) {
            return [];
        }
        $at = CarbonImmutable::now('UTC');
        $currency = CatalogCurrency::resolve($currencyId);
        $query = FlashSaleProduct::query()->whereIn('variant_id', $variantIds)
            ->whereHas('flashSale', fn ($sale) => $sale->where('tenant_id', $tenantId)->liveAt($at));
        $rows = $this->visibleEnrollments($query, $tenantId)
            ->with(['flashSale.translations', 'variant.product.translations'])->get();
        $cards = $this->productCards($rows, $tenantId, $currency, $at, false);
        $promotions = [];
        foreach ($rows as $row) {
            $card = $cards[$row->id];
            if (! $card['available_to_sell']) {
                continue;
            }
            $sale = $row->flashSale;
            $promotions[$row->variant_id] = [
                'id' => $sale->id,
                'name' => $sale->name,
                'slug' => $sale->slug,
                'starts_at' => $sale->starts_at,
                'ends_at' => $sale->ends_at,
                'server_time' => $at->toIso8601String(),
                'regular_price' => $card['regular_price'],
                'sale_price' => $card['sale_price'],
                'currency' => $card['currency'],
                'stock_limit' => $card['stock_limit'],
                'remaining_stock' => $card['remaining_stock'],
                'per_buyer_limit' => $card['per_buyer_limit'],
                'availability' => $card['availability'],
            ];
        }

        return $promotions;
    }

    private function visibleEnrollments(Builder|HasMany $query, int $tenantId): Builder|HasMany
    {
        return $query->where('flash_sale_products.tenant_id', $tenantId)
            ->withCurrentVendorApproval()
            ->where('flash_sale_products.is_active', 1)
            ->whereNull('flash_sale_products.archived_at')
            ->whereHas('variant', fn ($variant) => $variant->where('tenant_id', $tenantId)
                ->where('is_active', 1)->where('price', '>', 0)
                ->whereHas('product', fn ($product) => $product->where('products.tenant_id', $tenantId)->published()));
    }

    private function productCards(Collection $rows, int $tenantId, CatalogCurrency $currency, CarbonImmutable $at, bool $upcoming): array
    {
        if ($rows->isEmpty()) {
            return [];
        }
        $reserved = $this->allocations->reservedQuantities($tenantId, $rows->pluck('id')->unique()->all());
        $balances = InventoryBalance::query()->atCheckoutLocation()
            ->where('tenant_id', $tenantId)->whereIn('variant_id', $rows->pluck('variant_id')->unique())
            ->get()->keyBy('variant_id');
        $quotes = [];
        $cards = [];
        $baseCurrency = CatalogCurrency::resolve(0)->code;
        $context = new PriceContext($tenantId, currency: $baseCurrency, evaluatedAt: $at);

        foreach ($rows as $row) {
            $variant = $row->variant;
            $product = $variant?->product;
            $remaining = $row->stock_limit === null ? null : max(0, $row->stock_limit - $row->sold_count - ($reserved[$row->id] ?? 0));
            $physicallyAvailable = ($balances->get($row->variant_id)?->available ?? 0) > 0;
            $quote = $quotes[$row->variant_id] ??= $this->prices->forDisplay($context, (int) $row->variant_id);
            $salePrice = (string) $row->sale_price;
            $regularPrice = $quote->source['base']['unit_price'] ?? $variant?->price;
            $saleValid = $product !== null && $regularPrice !== null && bccomp($salePrice, (string) $regularPrice, 2) < 0;
            if ($saleValid && $row->max_markdown_per_unit !== null) {
                $saleValid = bccomp(bcsub((string) $regularPrice, $salePrice, 2), (string) $row->max_markdown_per_unit, 2) <= 0;
            }
            $flash = $quote->source['flash_sale'] ?? [];
            $enrollmentId = $flash['flash_sale_product_id'] ?? (($flash['reason'] ?? null) === 'sign_in_required' ? $flash['offer']['enrollment_id'] : null);
            $isWinning = $upcoming || (int) $enrollmentId === (int) $row->id;
            $availability = match (true) {
                ! $saleValid => 'unavailable',
                $remaining === 0 || ! $physicallyAvailable => 'sold_out',
                ! $isWinning => 'unavailable',
                default => 'available',
            };
            $cards[$row->id] = [
                'variant_id' => $row->variant_id,
                'product_id' => $product?->id,
                'product_slug' => $product?->slug,
                'product_name' => $product?->name,
                'image_url' => $product?->image_url,
                'regular_price' => $currency->price($regularPrice),
                'sale_price' => $availability === 'available' ? $currency->price($salePrice) : null,
                'currency' => $currency->code,
                'stock_limit' => $row->stock_limit,
                'sold_count' => $row->sold_count,
                'remaining_stock' => $remaining,
                'per_buyer_limit' => $row->per_buyer_limit,
                'availability' => $availability,
                'available_to_sell' => $availability === 'available',
            ];
        }

        return $cards;
    }

    private function withProducts(
        FlashSale $sale,
        array $products,
        CatalogCurrency $currency,
        CarbonImmutable $at,
        int $total,
        int $page,
        int $perPage,
    ): FlashSale {
        return $sale->forceFill([
            'public_products' => $products,
            'public_phase' => $sale->phase($at),
            'public_currency' => $currency->code,
            'public_server_time' => $at->toIso8601String(),
            'public_products_pagination' => [
                'total' => $total,
                'current_page' => $page,
                'per_page' => $perPage,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ]);
    }
}
