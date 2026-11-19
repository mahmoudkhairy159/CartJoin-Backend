<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services;

use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\Currency\App\Support\CatalogCurrency;
use Modules\PriceList\App\Contracts\PriceListResolverInterface;
use Modules\Pricing\App\Contracts\BuyerPayableCurrencyInterface;
use Modules\Pricing\App\Contracts\BuyerPriceQuoteServiceInterface;
use Modules\Pricing\App\Contracts\PriceResolverInterface;
use Modules\Pricing\App\DTOs\BuyerDisplayQuote;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;
use Modules\Product\App\Contracts\SellableVariantReadInterface;

final readonly class BuyerPriceQuoteService implements BuyerPriceQuoteServiceInterface
{
    public function __construct(
        private BuyerPayableCurrencyInterface $cartCurrency,
        private CurrencyServiceInterface $currencies,
        private SellableVariantReadInterface $variants,
        private PriceListResolverInterface $priceLists,
        private PriceResolverInterface $prices,
    ) {}

    public function display(int $tenantId, ?int $buyerId, array $variantIds, int $quantity, ?int $displayCurrencyId, bool $includeBreaks = false): array
    {
        $vendors = $this->variants->sellableVendors($tenantId, $variantIds);
        if ($vendors === []) {
            return [];
        }

        $evaluatedAt = now()->toImmutable();
        $defaultCode = (string) config('cart.default_currency', 'USD');
        $payable = $buyerId === null ? null : $this->cartCurrency->activeCurrency($tenantId, $buyerId);
        $default = $payable === null ? $this->currencies->findDefault($defaultCode) : null;
        $currency = $payable['code'] ?? $default?->code ?? $defaultCode;
        $currencyId = $payable['id'] ?? $default?->id;
        $catalogCurrency = $currency === $defaultCode || $currencyId === null ? null : CatalogCurrency::resolve((int) $currencyId);
        $displayCurrency = $displayCurrencyId === null ? null : CatalogCurrency::between($currency, $displayCurrencyId);
        if ($displayCurrency?->code === $currency) {
            $displayCurrency = null;
        }

        $listPrices = $this->priceLists->resolveMany(array_keys($vendors), $tenantId, $currency, $buyerId, $quantity, $evaluatedAt);
        $results = [];
        foreach ($variantIds as $variantId) {
            if (! array_key_exists($variantId, $vendors)) {
                continue;
            }

            $context = new PriceContext(
                tenantId: $tenantId,
                userId: $buyerId,
                vendorId: $vendors[$variantId],
                currency: $currency,
                quantity: $quantity,
                evaluatedAt: $evaluatedAt,
                guestBuyer: $buyerId === null,
                catalogCurrency: $catalogCurrency?->code === $currency ? $catalogCurrency : null,
                preloadedPriceListPrices: $listPrices,
            );
            $quote = $this->prices->forDisplay($context, $variantId);
            if (($quote->source['resolved'] ?? true) === false) {
                continue;
            }

            $unit = bcdiv($quote->gross->amount, (string) $quantity, 2);
            $flashApplied = ($quote->source['flash_sale']['applied'] ?? false) === true;
            $results[] = new BuyerDisplayQuote(
                variantId: $variantId,
                quantity: $quantity,
                payableUnitAmount: $unit,
                payableCurrency: $quote->currency,
                displayUnitAmount: $displayCurrency?->price($unit),
                displayCurrency: $displayCurrency?->code,
                evaluatedAt: $evaluatedAt->toISOString(),
                flashApplied: $flashApplied,
                flashEndsAt: $flashApplied ? $quote->source['flash_sale']['offer']['ends_at'] ?? null : null,
                quantityBreaks: $includeBreaks ? $this->quantityBreaks($variantId, $context, $unit, $displayCurrency) : [],
            );
        }

        return $results;
    }

    private function quantityBreaks(int $variantId, PriceContext $context, string $currentUnit, ?CatalogCurrency $displayCurrency): array
    {
        $at = $context->evaluatedAt();
        $quantities = $this->priceLists->futureQuantities($variantId, $context->tenantId, $context->currency, $context->userId, $context->quantity, $at);
        $breaks = [];
        foreach ($quantities as $quantity) {
            $quote = $this->prices->forDisplay(new PriceContext(
                tenantId: $context->tenantId,
                userId: $context->userId,
                vendorId: $context->vendorId,
                currency: $context->currency,
                quantity: $quantity,
                evaluatedAt: $at,
                guestBuyer: $context->guestBuyer,
                catalogCurrency: $context->catalogCurrency,
            ), $variantId);
            $snapshot = $quote->priceListSnapshot();
            $unit = bcdiv($quote->gross->amount, (string) $quantity, 2);
            if (($snapshot['price_list_version_id'] ?? null) === null
                || $snapshot['minimum_quantity'] !== $quantity || bccomp($unit, $currentUnit, 2) === 0) {
                continue;
            }

            $breaks[] = [
                'min_quantity' => $quantity,
                'payable_unit_amount' => $unit,
                'display_unit_amount' => $displayCurrency?->price($unit),
            ];
            $currentUnit = $unit;
        }

        return $breaks;
    }

    public function preview(int $tenantId, ?int $buyerId, int $variantId, int $quantity, ?string $couponCode, string $channel): ?PriceQuote
    {
        $vendors = $this->variants->sellableVendors($tenantId, [$variantId], requirePositiveBasePrice: false);
        if (! array_key_exists($variantId, $vendors)) {
            return null;
        }

        $context = new PriceContext(
            tenantId: $tenantId,
            userId: $buyerId,
            vendorId: $vendors[$variantId],
            currency: (string) config('cart.default_currency', 'USD'),
            couponCode: $couponCode,
            quantity: $quantity,
            evaluatedAt: now(),
            channel: $channel,
            guestBuyer: $buyerId === null,
        );
        $quote = $buyerId === null
            ? $this->prices->forDisplay($context, $variantId)
            : $this->prices->forCart($context, $variantId);

        return ($quote->source['resolved'] ?? true) ? $quote : null;
    }
}
