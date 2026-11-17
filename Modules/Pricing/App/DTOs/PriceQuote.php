<?php

declare(strict_types=1);

namespace Modules\Pricing\App\DTOs;

/**
 * Immutable output of the PriceResolver pipeline. Each stage returns a new
 * instance via withAmounts()/withSource() — the prior instance is never
 * mutated (research.md R7). snapshot() is the array shape Cart/Order copy
 * at placement time.
 */
final readonly class PriceQuote
{
    /**
     * @param  array<string,mixed>  $source  per-stage provenance metadata
     */
    public function __construct(
        public int $variantId,
        public Money $base,
        public Money $gross,
        public Money $discount,
        public Money $tax,
        public Money $subtotal,
        public string $currency,
        public array $source = [],
        public ?string $taxMode = null,
    ) {}

    /**
     * Return a new quote with money fields replaced. Source is preserved.
     */
    public function withAmounts(
        ?Money $base = null,
        ?Money $gross = null,
        ?Money $discount = null,
        ?Money $tax = null,
        ?Money $subtotal = null,
    ): self {
        return new self(
            variantId: $this->variantId,
            base: $base ?? $this->base,
            gross: $gross ?? $this->gross,
            discount: $discount ?? $this->discount,
            tax: $tax ?? $this->tax,
            subtotal: $subtotal ?? $this->subtotal,
            currency: $this->currency,
            source: $this->source,
            taxMode: $this->taxMode,
        );
    }

    /**
     * Return a new quote with an added/merged source entry for a stage.
     */
    public function withSource(string $stage, array $meta): self
    {
        return new self(
            variantId: $this->variantId,
            base: $this->base,
            gross: $this->gross,
            discount: $this->discount,
            tax: $this->tax,
            subtotal: $this->subtotal,
            currency: $this->currency,
            source: array_merge($this->source, [$stage => $meta]),
            taxMode: $this->taxMode,
        );
    }

    public function withTaxMode(string $taxMode): self
    {
        return new self(
            variantId: $this->variantId,
            base: $this->base,
            gross: $this->gross,
            discount: $this->discount,
            tax: $this->tax,
            subtotal: $this->subtotal,
            currency: $this->currency,
            source: $this->source,
            taxMode: $taxMode,
        );
    }

    /**
     * Immutable snapshot persisted into order_items at checkout freeze.
     * base/gross/discount/tax/subtotal are LINE amounts (unit × quantity);
     * unit_price is the per-unit figure derived back from the line base.
     *
     * @return array<string,mixed>
     */
    public function snapshot(): array
    {
        $qty = max(1, (int) ($this->source['base']['quantity'] ?? 1));
        $unitPrice = $qty === 1
            ? $this->base->amount
            : bcdiv($this->base->amount, (string) $qty, 2);

        return [
            'variant_id' => $this->variantId,
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'gross_amount' => $this->gross->amount,
            'discount_amount' => $this->discount->amount,
            'tax_amount' => $this->tax->amount,
            'subtotal' => $this->subtotal->amount,
            'currency' => $this->currency,
            'tax_mode' => $this->taxMode,
            'source' => $this->source,
        ];
    }

    /**
     * Compare this quote against another (typically the prior cart-line quote
     * vs a freshly resolved one). Returns the per-field drift so the Cart
     * module can surface mid-checkout price changes explicitly — never a
     * silent charge difference (spec Edge Case "Mid-checkout flash-sale
     * expiry"). Empty array ⇔ no drift.
     *
     * @return array<string,array{from:string,to:string}>
     */
    public function compare(self $other): array
    {
        $fields = [
            'unit_price' => [$this->base->amount, $other->base->amount],
            'gross' => [$this->gross->amount, $other->gross->amount],
            'discount' => [$this->discount->amount, $other->discount->amount],
            'tax' => [$this->tax->amount, $other->tax->amount],
            'subtotal' => [$this->subtotal->amount, $other->subtotal->amount],
        ];

        $drift = [];
        foreach ($fields as $name => [$from, $to]) {
            if (bccomp($from, $to, 2) !== 0) {
                $drift[$name] = ['from' => $from, 'to' => $to];
            }
        }

        return $drift;
    }
}
