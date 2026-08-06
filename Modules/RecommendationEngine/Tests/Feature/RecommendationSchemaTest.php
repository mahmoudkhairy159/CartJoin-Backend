<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\RecommendationEngine\App\Enums\ProductRelationType;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;
use Tests\TestCase;

/**
 * Schema assertions for the four new RecommendationEngine tables and their
 * enum storage (Constitution Principle III — tinyInteger, never DB enum).
 *
 * Per project policy, tests are written but NOT executed without explicit
 * confirmation.
 */
final class RecommendationSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_relations_table_matches_data_model(): void
    {
        $this->assertTrue(Schema::hasTable('product_relations'));
        $this->assertTrue(Schema::hasColumns('product_relations', [
            'id', 'tenant_id', 'product_id', 'related_product_id',
            'type', 'score', 'placement', 'sort_order', 'created_at', 'updated_at',
        ]));

        $typeType = Schema::getColumnType('product_relations', 'type');
        $this->assertContains($typeType, ['integer', 'smallint', 'tinyint', 'bigint']);

        $indexes = collect(Schema::getIndexes('product_relations'));
        $this->assertTrue($indexes->contains(
            fn ($idx) => in_array('tenant_id', $idx['columns'], true)
                && in_array('product_id', $idx['columns'], true)
                && in_array('related_product_id', $idx['columns'], true)
                && in_array('type', $idx['columns'], true)
                && (bool) $idx['unique'],
        ), 'product_relations unique (tenant_id, product_id, related_product_id, type) missing');
    }

    public function test_recommendation_exclusions_table_matches_data_model(): void
    {
        $this->assertTrue(Schema::hasTable('recommendation_exclusions'));
        $this->assertTrue(Schema::hasColumns('recommendation_exclusions', [
            'id', 'tenant_id', 'product_id', 'scope', 'created_at', 'updated_at',
        ]));

        $this->assertContains(
            Schema::getColumnType('recommendation_exclusions', 'scope'),
            ['integer', 'smallint', 'tinyint', 'bigint'],
        );
    }

    public function test_recommendation_rankings_table_matches_data_model(): void
    {
        $this->assertTrue(Schema::hasTable('recommendation_rankings'));
        $this->assertTrue(Schema::hasColumns('recommendation_rankings', [
            'id', 'tenant_id', 'rail', 'scope_key', 'product_id',
            'score', 'rank', 'generated_at', 'created_at', 'updated_at',
        ]));
    }

    public function test_recommendation_metrics_table_matches_data_model(): void
    {
        $this->assertTrue(Schema::hasTable('recommendation_metrics'));
        $this->assertTrue(Schema::hasColumns('recommendation_metrics', [
            'id', 'tenant_id', 'rail', 'product_id', 'day',
            'impressions', 'clicks', 'created_at', 'updated_at',
        ]));
    }

    public function test_enums_have_expected_values(): void
    {
        $this->assertSame([1, 2, 3], ProductRelationType::values());
        $this->assertSame([1, 2, 3, 4, 5], RecommendationExclusionScope::values());
        $this->assertSame([1, 2, 3, 4], RecommendationPlacement::values());
        $this->assertSame([1, 2, 3, 4, 5, 6], RecommendationRail::values());

        // Standard helper set (Constitution III).
        $this->assertTrue(ProductRelationType::isValidValue(1));
        $this->assertTrue(ProductRelationType::isValidName('SIMILAR'));
        $this->assertFalse(ProductRelationType::isValidValue(0)); // 0 is never an enum value
    }
}
