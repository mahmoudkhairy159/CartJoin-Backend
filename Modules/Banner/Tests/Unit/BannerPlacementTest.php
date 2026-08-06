<?php

declare(strict_types=1);

namespace Modules\Banner\Tests\Unit;

use Modules\Banner\App\Enums\BannerPlacement;
use Tests\TestCase;

/**
 * REQ-038-004 — BannerPlacement enum helper methods.
 *
 * Tests both the original custom methods (`values()`, `labels()`, `keys()`,
 * `fromKey()`, `key()`, `label()`) and the newly-added standard helpers
 * (`getValues()`, `getNames()`, `toArray()`, `isValidValue()`,
 * `isValidName()`).
 */
class BannerPlacementTest extends TestCase
{
    // -----------------------------------------------------------------
    // Existing custom methods
    // -----------------------------------------------------------------

    public function test_values_returns_all_int_values(): void
    {
        $this->assertEquals([1, 2, 3, 4, 5, 6], BannerPlacement::values());
    }

    public function test_labels_returns_six_labels(): void
    {
        $labels = BannerPlacement::labels();

        $this->assertCount(6, $labels);

        // assertContainsOnly() is deprecated in PHPUnit 11.5 — assert directly.
        foreach ($labels as $label) {
            $this->assertIsString($label);
        }
    }

    public function test_keys_returns_all_machine_keys(): void
    {
        $expected = [
            'homepage_hero',
            'homepage_promo',
            'category_top',
            'product_page_side',
            'popup',
            'sidebar_sticky',
        ];

        $this->assertEquals($expected, BannerPlacement::keys());
    }

    public function test_from_key_resolves_known_key(): void
    {
        $case = BannerPlacement::fromKey('homepage_hero');

        $this->assertNotNull($case);
        $this->assertSame(BannerPlacement::HOMEPAGE_HERO, $case);
        $this->assertSame(1, $case->value);
    }

    public function test_from_key_returns_null_for_unknown_key(): void
    {
        $this->assertNull(BannerPlacement::fromKey('nonexistent'));
        $this->assertNull(BannerPlacement::fromKey(null));
    }

    public function test_key_returns_machine_key_for_each_case(): void
    {
        $this->assertSame('homepage_hero', BannerPlacement::HOMEPAGE_HERO->key());
        $this->assertSame('homepage_promo', BannerPlacement::HOMEPAGE_PROMO->key());
        $this->assertSame('category_top', BannerPlacement::CATEGORY_TOP->key());
        $this->assertSame('product_page_side', BannerPlacement::PRODUCT_PAGE_SIDE->key());
        $this->assertSame('popup', BannerPlacement::POPUP->key());
        $this->assertSame('sidebar_sticky', BannerPlacement::SIDEBAR_STICKY->key());
    }

    public function test_label_returns_string_for_each_case(): void
    {
        foreach (BannerPlacement::cases() as $case) {
            $this->assertIsString($case->label());
            $this->assertNotEmpty($case->label());
        }
    }

    // -----------------------------------------------------------------
    // New standard helpers
    // -----------------------------------------------------------------

    public function test_get_values_returns_same_as_values(): void
    {
        $this->assertEquals(BannerPlacement::values(), BannerPlacement::getValues());
        $this->assertEquals([1, 2, 3, 4, 5, 6], BannerPlacement::getValues());
    }

    public function test_get_names_returns_all_case_names(): void
    {
        $expected = [
            'HOMEPAGE_HERO',
            'HOMEPAGE_PROMO',
            'CATEGORY_TOP',
            'PRODUCT_PAGE_SIDE',
            'POPUP',
            'SIDEBAR_STICKY',
        ];

        $this->assertEquals($expected, BannerPlacement::getNames());
    }

    public function test_to_array_returns_name_value_pairs(): void
    {
        $array = BannerPlacement::toArray();

        $this->assertSame([
            'HOMEPAGE_HERO' => 1,
            'HOMEPAGE_PROMO' => 2,
            'CATEGORY_TOP' => 3,
            'PRODUCT_PAGE_SIDE' => 4,
            'POPUP' => 5,
            'SIDEBAR_STICKY' => 6,
        ], $array);
    }

    public function test_is_valid_value_returns_true_for_all_valid_int_values(): void
    {
        foreach (BannerPlacement::getValues() as $value) {
            $this->assertTrue(BannerPlacement::isValidValue($value), "Value {$value} should be valid.");
            $this->assertTrue(BannerPlacement::isValidValue((string) $value), "String value '{$value}' should be valid.");
        }
    }

    public function test_is_valid_value_returns_false_for_invalid(): void
    {
        $this->assertFalse(BannerPlacement::isValidValue(0));
        $this->assertFalse(BannerPlacement::isValidValue(7));
        $this->assertFalse(BannerPlacement::isValidValue(99));
        $this->assertFalse(BannerPlacement::isValidValue(-1));
    }

    public function test_is_valid_name_returns_true_for_all_valid_names(): void
    {
        foreach (BannerPlacement::getNames() as $name) {
            $this->assertTrue(BannerPlacement::isValidName($name), "Name {$name} should be valid.");
        }
    }

    public function test_is_valid_name_returns_false_for_invalid(): void
    {
        $this->assertFalse(BannerPlacement::isValidName('NONEXISTENT'));
        $this->assertFalse(BannerPlacement::isValidName('homepage_hero')); // that's a key, not a name
        $this->assertFalse(BannerPlacement::isValidName(''));
    }

    public function test_all_cases_have_distinct_values(): void
    {
        $values = BannerPlacement::getValues();
        $this->assertCount(6, array_unique($values), 'Each case must have a distinct value.');
    }
}
