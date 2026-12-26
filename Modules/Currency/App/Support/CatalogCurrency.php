<?php

declare(strict_types=1);

namespace Modules\Currency\App\Support;

use Illuminate\Support\Collection;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\Currency\App\Models\Currency;

/** Catalog prices originate in the cart's configured base currency. Rates are units per USD. */
final readonly class CatalogCurrency
{
    public const PRICE_FORMAT = '/^\d{1,12}(\.\d{1,2})?$/D';

    public function __construct(public string $code, private string $baseRate, private string $displayRate) {}

    public static function resolve(int $currencyId): self
    {
        $target = $currencyId > 0 ? Currency::query()->where('is_active', 1)->find($currencyId) : null;

        return self::fromCatalog($target);
    }

    public static function payable(Currency $currency): self
    {
        return self::fromCatalog($currency);
    }

    private static function fromCatalog(?Currency $target): self
    {
        $base = app(CurrencyServiceInterface::class)->findDefault((string) config('cart.default_currency', 'USD'));

        return self::fromRates($base, $target)
            ?? new self((string) ($base?->code ?? config('cart.default_currency', 'USD')), '1', '1');
    }

    public static function between(string $payableCurrency, int $displayCurrencyId): ?self
    {
        $base = Currency::withoutActiveScope()->where('code', $payableCurrency)->first();
        $target = Currency::query()->where('is_active', 1)->find($displayCurrencyId);

        return self::fromRates($base, $target);
    }

    private static function fromRates(?Currency $base, ?Currency $target): ?self
    {
        if ($base?->exchange_rate === null || $target?->exchange_rate === null
            || bccomp((string) $base->exchange_rate, '0', 6) <= 0
            || bccomp((string) $target->exchange_rate, '0', 6) <= 0) {
            return null;
        }

        return new self($target->code, (string) $base->exchange_rate, (string) $target->exchange_rate);
    }

    public function price(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $converted = bcdiv(bcmul((string) $value, $this->displayRate, 10), $this->baseRate, 8);

        return bcadd($converted, '0.005', 2);
    }

    public function bounds(array $filters): array
    {
        foreach (['minPrice', 'maxPrice'] as $key) {
            if (isset($filters[$key]) && is_scalar($filters[$key]) && preg_match(self::PRICE_FORMAT, (string) $filters[$key])) {
                $filters[$key] = bcdiv(bcmul((string) $filters[$key], $this->baseRate, 12), $this->displayRate, 8);
            } else {
                unset($filters[$key]);
            }
        }

        return $filters;
    }

    public function present(array $bundle): array
    {
        foreach (['sections', 'products', 'related_products', 'data'] as $list) {
            if (isset($bundle[$list]) && (is_array($bundle[$list]) || $bundle[$list] instanceof Collection)) {
                $bundle[$list] = collect($bundle[$list])->map(fn ($entry) => is_array($entry) ? $this->present($entry) : $entry)->all();
            }
        }
        if (isset($bundle['product'])) {
            $bundle['product'] = $this->present($bundle['product']);
            if (isset($bundle['seo']['json_ld']['offers']['price'])) {
                $offer = &$bundle['seo']['json_ld']['offers'];
                $offer['price'] = $this->price($offer['price']);
                $offer['priceCurrency'] = $this->code;
                unset($offer);
            }
        }
        if (isset($bundle['variants'])) {
            $bundle['currency'] = $this->code;
            $bundle['variants'] = collect($bundle['variants'])->map(fn ($v) => array_merge($v, [
                'price' => $this->price($v['price']), 'compare_at_price' => $this->price($v['compare_at_price'] ?? null),
            ]))->all();
        }

        return $bundle;
    }
}
