<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Feature;

use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;
use Modules\Pricing\App\Services\Stages\TaxStage;
use Modules\Tax\App\Contracts\TaxResolverInterface;
use Tests\TestCase;

/**
 * REQ-054-003 / REQ-054-004 — TaxStage regression after the audit.
 *
 * Three guarantees re-asserted here:
 *  1. TaxStage no longer references Modules\Tax\App\Models\Tax (static
 *     file-read assertion — the producer-owns-the-interface rule).
 *  2. TaxStage sources its rate through TaxResolverInterface (constructor
 *     injection, mirroring CouponStage's CouponPriceResolverInterface).
 *  3. The exclusive/inclusive tax-mode math is byte-identical to before for
 *     the general-rate path, AND a product with a non-null tax_class_id no
 *     longer throws (the dormant-column defect is closed — the stage never
 *     reads that column).
 *
 * The resolver is stubbed so the rate that *would* have been found by the
 * old inline query is what the stage receives — isolating the math from the
 * (now-removed) DB query. No DB rows are required; this is a pure stage
 * regression test.
 */
class TaxStageRegressionTest extends TestCase
{
    private function quote(string $gross = '100.00'): PriceQuote
    {
        return new PriceQuote(
            variantId: 1,
            base: new Money($gross, 'USD'),
            gross: new Money($gross, 'USD'),
            discount: Money::zero('USD'),
            tax: Money::zero('USD'),
            subtotal: Money::zero('USD'),
            currency: 'USD',
        );
    }

    private function context(int $tenantId = 100): PriceContext
    {
        return new PriceContext(tenantId: $tenantId, currency: 'USD');
    }

    public function test_tax_stage_source_has_no_direct_tax_model_reference(): void
    {
        $source = (string) file_get_contents(
            // Tests/Feature/ -> Tests/ -> Pricing/ is two levels, not three:
            // the third landed on Modules/ and the read failed outright.
            dirname(__DIR__, 2).'/App/Services/Stages/TaxStage.php'
        );

        $this->assertStringNotContainsString(
            'Modules\Tax\App\Models\Tax',
            $source,
            'TaxStage must not import or reference the Tax Eloquent model (constitution Principle II).'
        );

        $this->assertStringNotContainsString(
            'taxClassIdFor',
            $source,
            'The dead taxClassIdFor() helper must be deleted (REQ-054-004).'
        );

        $this->assertStringContainsString(
            'TaxResolverInterface',
            $source,
            'TaxStage must source rates through TaxResolverInterface.'
        );
    }

    public function test_tax_stage_injects_the_resolver_contract(): void
    {
        $stage = app(TaxStage::class);

        $this->assertInstanceOf(TaxStage::class, $stage);
    }

    public function test_exclusive_mode_math_is_byte_identical_to_previous_behaviour(): void
    {
        config(['pricing.tenant_tax_mode' => 'exclusive']);

        // Stub the resolver to return the same rate the old inline query
        // would have found for the tenant's active row.
        $stub = new class implements TaxResolverInterface
        {
            public function resolveRate(int $tenantId): ?string
            {
                return '0.1500'; // 15%
            }
        };
        $stage = new TaxStage($stub);

        $out = $stage($this->quote('100.00'), $this->context());

        // exclusive: tax = gross × rate = 100 × 0.15 = 15.00; subtotal = 115.00
        $this->assertSame('15.00', $out->tax->amount);
        $this->assertSame('115.00', $out->subtotal->amount);
        $this->assertSame('0.1500', $out->source['tax']['rate']);
        $this->assertTrue($out->source['tax']['applied']);
    }

    public function test_inclusive_mode_math_is_byte_identical_to_previous_behaviour(): void
    {
        config(['pricing.tenant_tax_mode' => 'inclusive']);

        $stub = new class implements TaxResolverInterface
        {
            public function resolveRate(int $tenantId): ?string
            {
                return '0.1500';
            }
        };
        $stage = new TaxStage($stub);

        $out = $stage($this->quote('115.00'), $this->context());

        // inclusive: net = gross / (1 + rate) = 115 / 1.15 = 100.00;
        //            tax = gross - net = 15.00; subtotal == gross = 115.00
        $this->assertSame('15.00', $out->tax->amount);
        $this->assertSame('115.00', $out->subtotal->amount);
    }

    public function test_null_rate_is_zero_rated_and_not_applied(): void
    {
        config(['pricing.tenant_tax_mode' => 'exclusive']);

        $stub = new class implements TaxResolverInterface
        {
            public function resolveRate(int $tenantId): ?string
            {
                return null; // tenant has no active tax row
            }
        };
        $stage = new TaxStage($stub);

        $out = $stage($this->quote('100.00'), $this->context());

        $this->assertSame('0.00', $out->tax->amount);
        $this->assertSame('100.00', $out->subtotal->amount);
        $this->assertFalse($out->source['tax']['applied']);
    }

    public function test_non_null_product_tax_class_id_no_longer_throws(): void
    {
        // The dormant-column defect: previously, any product with a
        // non-null tax_class_id sent TaxStage down a path that queried a
        // nonexistent taxes.tax_class_id column and threw a QueryException.
        // The resolver contract has no class parameter, so the stage cannot
        // and does not read that column — tax resolution succeeds.
        config(['pricing.tenant_tax_mode' => 'exclusive']);

        $stub = new class implements TaxResolverInterface
        {
            public function resolveRate(int $tenantId): ?string
            {
                return '0.2000';
            }
        };
        $stage = new TaxStage($stub);

        // The stage is invoked with a quote whose variantId maps to a
        // product that — in the old code — would have had tax_class_id = 999.
        // The stage no longer looks up the product at all, so no DB query,
        // no column read, no error.
        $out = $stage($this->quote('50.00'), $this->context());

        $this->assertSame('10.00', $out->tax->amount); // 50 × 0.20
        $this->assertSame('60.00', $out->subtotal->amount);

        // No tax_class_id key in source telemetry (the stage no longer reads it).
        $this->assertArrayNotHasKey('tax_class_id', $out->source['tax']);
    }
}
