<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Unit;

use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceQuote;
use Tests\TestCase;

/**
 * S5 — Snapshot immutability + compare() drift detection.
 *
 * Verifies the readonly PriceQuote value object:
 *   - snapshot() returns a stable array regardless of later pipeline changes
 *   - withAmounts/withSource return NEW instances (no mutation)
 *   - compare() reports per-field drift between two quotes
 */
class PriceQuoteCompareTest extends TestCase
{
    private function quote(string $gross, string $discount = '0.00', string $tax = '0.00'): PriceQuote
    {
        $base = new Money($gross, 'USD');
        $grossMoney = new Money($gross, 'USD');

        return new PriceQuote(
            variantId: 1,
            base: $base,
            gross: $grossMoney,
            discount: new Money($discount, 'USD'),
            tax: new Money($tax, 'USD'),
            subtotal: $grossMoney,
            currency: 'USD',
        );
    }

    public function test_snapshot_is_immutable_after_withamounts(): void
    {
        $original = $this->quote('19.99');
        $snapshotBefore = $original->snapshot();

        // Simulate a later stage producing a new quote.
        $modified = $original->withAmounts(gross: new Money('15.99', 'USD'));

        // The original snapshot must not have changed.
        $this->assertSame($snapshotBefore, $original->snapshot());
        $this->assertSame('19.99', $original->snapshot()['gross_amount']);
        $this->assertSame('15.99', $modified->snapshot()['gross_amount']);
    }

    public function test_withamounts_returns_new_instance(): void
    {
        $original = $this->quote('10.00');

        $modified = $original->withAmounts(gross: new Money('8.00', 'USD'));

        $this->assertNotSame($original, $modified);
        $this->assertSame('10.00', $original->gross->amount, 'original must be unchanged');
        $this->assertSame('8.00', $modified->gross->amount);
    }

    public function test_withsource_returns_new_instance_and_merges(): void
    {
        $original = $this->quote('10.00');

        $modified = $original->withSource('base', ['rule' => 'variant.price']);
        $modified2 = $modified->withSource('flash_sale', ['applied' => false]);

        $this->assertSame([], $original->source);
        $this->assertArrayHasKey('base', $modified2->source);
        $this->assertArrayHasKey('flash_sale', $modified2->source);
    }

    public function test_compare_reports_drift_on_changed_fields_only(): void
    {
        $prior = $this->quote('19.99', discount: '0.00', tax: '2.40');
        $current = $prior->withAmounts(
            gross: new Money('19.99', 'USD'),
            discount: new Money('4.00', 'USD'),
            tax: new Money('1.92', 'USD'),
        );

        $drift = $prior->compare($current);

        // gross unchanged → not reported; discount & tax changed.
        $this->assertArrayNotHasKey('gross', $drift);
        $this->assertArrayHasKey('discount', $drift);
        $this->assertArrayHasKey('tax', $drift);
        $this->assertSame('0.00', $drift['discount']['from']);
        $this->assertSame('4.00', $drift['discount']['to']);
    }

    public function test_compare_returns_empty_when_identical(): void
    {
        $a = $this->quote('19.99', discount: '2.00', tax: '1.50');
        $b = $this->quote('19.99', discount: '2.00', tax: '1.50');

        $this->assertSame([], $a->compare($b));
    }

    public function test_vendor_floor_caps_remaining_stacked_discount_at_line_quantity(): void
    {
        $quote = $this->quote('20.00')->withSource('base', ['quantity' => 2]);
        $stackable = $quote->withPriceListSnapshot(['vendor_agreement' => ['unit_floor' => '8.00', 'allow_stacking' => true]]);
        $exclusive = $quote->withPriceListSnapshot(['vendor_agreement' => ['unit_floor' => '8.00', 'allow_stacking' => false]]);

        $this->assertNull($quote->contractedDiscountLimit());
        $this->assertSame('4.00', $stackable->contractedDiscountLimit());
        $this->assertSame('1.00', $stackable->withAmounts(gross: new Money('17.00', 'USD'))->contractedDiscountLimit());
        $this->assertSame('0.00', $exclusive->contractedDiscountLimit());
    }
}
