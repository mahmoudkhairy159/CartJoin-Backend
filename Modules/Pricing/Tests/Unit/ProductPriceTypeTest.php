<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Unit;

use Modules\Pricing\App\Enums\ProductPriceType;
use Tests\TestCase;

/**
 * ProductPriceType enum — tinyInteger-backed per the project's standing enum
 * rule (standard int-backed enum pattern). Spec Decision #3.
 */
class ProductPriceTypeTest extends TestCase
{
    public function test_values_are_tinyinteger(): void
    {
        $values = ProductPriceType::values();

        $this->assertSame([1, 2, 3], $values);
    }

    public function test_default_value_for_regular(): void
    {
        $this->assertSame(1, ProductPriceType::REGULAR->value);
    }

    public function test_labels_return_localized_strings(): void
    {
        // labels() is a 0-indexed list (one label per case, in declaration order).
        // Test env loads the English lang catalog (pricing::app.product-price.type.*).
        $labels = ProductPriceType::labels();

        $this->assertCount(3, $labels);
        $this->assertSame(['Regular', 'Wholesale', 'Member'], $labels);
    }

    public function test_each_case_has_a_label(): void
    {
        foreach (ProductPriceType::cases() as $case) {
            $this->assertNotEmpty($case->label());
        }
    }

    // ─── Standard helper set (036-pricing-audit REQ-036-005) ────────────────

    public function test_get_values_returns_every_backing_value(): void
    {
        $this->assertSame([1, 2, 3], ProductPriceType::getValues());
    }

    public function test_get_names_returns_every_case_name(): void
    {
        $this->assertSame(['REGULAR', 'WHOLESALE', 'MEMBER'], ProductPriceType::getNames());
    }

    public function test_to_array_pairs_names_with_values(): void
    {
        $this->assertSame([
            'REGULAR' => 1,
            'WHOLESALE' => 2,
            'MEMBER' => 3,
        ], ProductPriceType::toArray());
    }

    public function test_is_valid_value_accepts_known_values_and_rejects_others(): void
    {
        $this->assertTrue(ProductPriceType::isValidValue(1));
        $this->assertTrue(ProductPriceType::isValidValue('3'));
        $this->assertFalse(ProductPriceType::isValidValue(99));
    }

    public function test_is_valid_name_accepts_known_names_and_rejects_others(): void
    {
        $this->assertTrue(ProductPriceType::isValidName('WHOLESALE'));
        $this->assertFalse(ProductPriceType::isValidName('wholesale'));
        $this->assertFalse(ProductPriceType::isValidName('PLATINUM'));
    }

    /**
     * The helper set is additive: values()/labels() are still called by the
     * Store/Update FormRequests on both surfaces, so they must keep working.
     */
    public function test_legacy_helpers_still_agree_with_the_new_ones(): void
    {
        $this->assertSame(ProductPriceType::values(), ProductPriceType::getValues());
        $this->assertCount(count(ProductPriceType::getNames()), ProductPriceType::labels());
    }
}
