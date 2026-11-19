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
 *  3. Exclusive and inclusive tax use the tenant's general rate without
 *     looking up a product tax class.
 *
 * The resolver stub returns the stored percentage as a decimal string.
 * TaxStage converts it to a fraction before calculating the tax.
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

    public function test_exclusive_tax_converts_the_stored_percentage_to_a_fraction(): void
    {
        config(['pricing.tenant_tax_mode' => 'exclusive']);

        $stub = new class implements TaxResolverInterface
        {
            public function resolveRate(int $tenantId): ?string
            {
                return '15.0000';
            }
        };
        $stage = new TaxStage($stub);

        $out = $stage($this->quote('100.00'), $this->context());

        // exclusive: tax = gross × rate = 100 × 0.15 = 15.00; subtotal = 115.00
        $this->assertSame('15.00', $out->tax->amount);
        $this->assertSame('115.00', $out->subtotal->amount);
        $this->assertSame('0.150000', $out->source['tax']['rate']);
        $this->assertTrue($out->source['tax']['applied']);
    }

    public function test_inclusive_tax_extracts_tax_using_the_stored_percentage(): void
    {
        config(['pricing.tenant_tax_mode' => 'inclusive']);

        $stub = new class implements TaxResolverInterface
        {
            public function resolveRate(int $tenantId): ?string
            {
                return '15.0000';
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

    public function test_general_tax_does_not_read_product_tax_class(): void
    {
        config(['pricing.tenant_tax_mode' => 'exclusive']);

        $stub = new class implements TaxResolverInterface
        {
            public function resolveRate(int $tenantId): ?string
            {
                return '20.0000';
            }
        };
        $stage = new TaxStage($stub);

        $out = $stage($this->quote('50.00'), $this->context());

        $this->assertSame('10.00', $out->tax->amount); // 50 × 0.20
        $this->assertSame('60.00', $out->subtotal->amount);

        // No tax_class_id key in source telemetry (the stage no longer reads it).
        $this->assertArrayNotHasKey('tax_class_id', $out->source['tax']);
    }
}
