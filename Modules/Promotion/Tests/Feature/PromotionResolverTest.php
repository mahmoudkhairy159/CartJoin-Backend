<?php

declare(strict_types=1);

namespace Modules\Promotion\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Models\Promotion;
use Modules\Promotion\App\Services\PromotionPriceResolver;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * Regression tests for the PromotionPriceResolver — specifically the
 * `status = true` → `status = 'active'` fix (046-promotion T021-FIX).
 *
 * Before the fix, MySQL compared boolean true against the string enum column
 * index, matching 'draft' (index 1) instead of 'active'. After the fix,
 * only promotions with status=active and an in-window date range are selected.
 */
class PromotionResolverTest extends TestCase
{
    use RefreshDatabase;

    private PromotionPriceResolver $resolver;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resolver = app(PromotionPriceResolver::class);

        $this->tenant = Tenant::create([
            'code' => 'RSV_'.strtoupper(substr(md5(static::class), 0, 6)),
            'email' => 'rsv.'.strtolower(substr(md5(static::class), 0, 6)).'@example.test',
            'phone' => '+8900000001',
            'is_active' => 1,
        ]);
    }

    public function test_draft_promotion_is_never_applied(): void
    {
        $promotion = Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Draft Promo',
            'type' => 'percentage_discount',
            'status' => PromotionStatus::DRAFT->value,
            'priority' => 10,
            'is_stackable' => true,
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->addDays(30),
        ]);

        $result = $this->resolver->resolve(
            tenantId: $this->tenant->id,
            productId: null,
            evaluatedAt: now(),
        );

        // Draft promotions must never be resolved.
        $this->assertNull($result);
    }

    public function test_active_in_window_promotion_is_applied(): void
    {
        $promotion = Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Active Promo',
            'type' => 'percentage_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 10,
            'is_stackable' => false,
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->addDays(30),
        ]);

        $promotion->rewards()->create([
            'tenant_id' => $this->tenant->id,
            'reward_type' => 'percentage_off',
            'payload_json' => ['value' => '15.00'],
        ]);

        $result = $this->resolver->resolve(
            tenantId: $this->tenant->id,
            productId: null,
            evaluatedAt: now(),
        );

        $this->assertNotNull($result);
        $this->assertSame($promotion->id, $result->promotionId);
        $this->assertTrue($result->eligible);
        $this->assertSame('percentage_off', $result->rewardType);
        $this->assertSame(['value' => '15.00'], $result->rewardPayload);
        $this->assertFalse($result->isStackable);
    }

    public function test_expired_promotion_is_not_applied(): void
    {
        Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Expired Promo',
            'type' => 'fixed_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 10,
            'is_stackable' => true,
            'starts_at' => now()->subDays(60),
            'ends_at' => now()->subDays(1),
        ]);

        $result = $this->resolver->resolve(
            tenantId: $this->tenant->id,
            productId: null,
            evaluatedAt: now(),
        );

        $this->assertNull($result);
    }

    public function test_not_yet_started_promotion_is_not_applied(): void
    {
        Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Future Promo',
            'type' => 'fixed_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 10,
            'is_stackable' => true,
            'starts_at' => now()->addDays(5),
            'ends_at' => now()->addDays(30),
        ]);

        $result = $this->resolver->resolve(
            tenantId: $this->tenant->id,
            productId: null,
            evaluatedAt: now(),
        );

        $this->assertNull($result);
    }

    public function test_cancelled_promotion_is_not_applied(): void
    {
        Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Cancelled Promo',
            'type' => 'fixed_discount',
            'status' => PromotionStatus::CANCELLED->value,
            'priority' => 10,
            'is_stackable' => true,
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->addDays(30),
        ]);

        $result = $this->resolver->resolve(
            tenantId: $this->tenant->id,
            productId: null,
            evaluatedAt: now(),
        );

        $this->assertNull($result);
    }

    public function test_higher_priority_promotion_is_selected(): void
    {
        $low = Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Low Priority',
            'type' => 'fixed_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 1,
            'is_stackable' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
        ]);

        $low->rewards()->create([
            'tenant_id' => $this->tenant->id,
            'reward_type' => 'fixed_off',
            'payload_json' => ['value' => '5.00'],
        ]);

        $high = Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'High Priority',
            'type' => 'percentage_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 100,
            'is_stackable' => false,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
        ]);

        $high->rewards()->create([
            'tenant_id' => $this->tenant->id,
            'reward_type' => 'percentage_off',
            'payload_json' => ['value' => '25.00'],
        ]);

        $result = $this->resolver->resolve(
            tenantId: $this->tenant->id,
            productId: null,
            evaluatedAt: now(),
        );

        // Higher priority promotion wins.
        $this->assertNotNull($result);
        $this->assertSame($high->id, $result->promotionId);
        $this->assertSame('percentage_off', $result->rewardType);
    }

    public function test_product_targeting_excludes_non_eligible_product(): void
    {
        $promotion = Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Product Specific',
            'type' => 'percentage_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 10,
            'is_stackable' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
        ]);

        $promotion->rules()->create([
            'tenant_id' => $this->tenant->id,
            'condition_type' => 'product',
            'payload_json' => ['product_id' => 42],
        ]);

        $promotion->rewards()->create([
            'tenant_id' => $this->tenant->id,
            'reward_type' => 'percentage_off',
            'payload_json' => ['value' => '10.00'],
        ]);

        // Product 99 is not in the targeting rules.
        $result = $this->resolver->resolve(
            tenantId: $this->tenant->id,
            productId: 99,
            evaluatedAt: now(),
        );

        $this->assertNotNull($result);
        $this->assertFalse($result->eligible);
        $this->assertNull($result->rewardType);
    }

    public function test_product_targeting_includes_eligible_product(): void
    {
        $promotion = Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Product Specific',
            'type' => 'percentage_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 10,
            'is_stackable' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
        ]);

        $promotion->rules()->create([
            'tenant_id' => $this->tenant->id,
            'condition_type' => 'product',
            'payload_json' => ['product_ids' => [10, 20, 30]],
        ]);

        $promotion->rewards()->create([
            'tenant_id' => $this->tenant->id,
            'reward_type' => 'percentage_off',
            'payload_json' => ['value' => '20.00'],
        ]);

        // Product 20 is in the targeting rules.
        $result = $this->resolver->resolve(
            tenantId: $this->tenant->id,
            productId: 20,
            evaluatedAt: now(),
        );

        $this->assertNotNull($result);
        $this->assertTrue($result->eligible);
        $this->assertSame('percentage_off', $result->rewardType);
    }

    public function test_no_product_targeting_means_all_products_eligible(): void
    {
        $promotion = Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'All Products',
            'type' => 'percentage_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 10,
            'is_stackable' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
        ]);

        $promotion->rewards()->create([
            'tenant_id' => $this->tenant->id,
            'reward_type' => 'percentage_off',
            'payload_json' => ['value' => '5.00'],
        ]);

        $result = $this->resolver->resolve(
            tenantId: $this->tenant->id,
            productId: 999,
            evaluatedAt: now(),
        );

        $this->assertNotNull($result);
        $this->assertTrue($result->eligible);
    }

    /**
     * starts_at/ends_at are nullable, so an always-on promotion has no bounds
     * at all. Comparing the raw columns would drop it from the result set.
     */
    public function test_open_ended_promotion_is_applied(): void
    {
        $promotion = Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Always On',
            'type' => 'percentage_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 10,
            'is_stackable' => true,
            'starts_at' => null,
            'ends_at' => null,
        ]);

        $promotion->rewards()->create([
            'tenant_id' => $this->tenant->id,
            'reward_type' => 'percentage_off',
            'payload_json' => ['value' => '5.00'],
        ]);

        $result = $this->resolver->resolve(
            tenantId: $this->tenant->id,
            productId: null,
            evaluatedAt: now(),
        );

        $this->assertNotNull($result);
        $this->assertSame($promotion->id, $result->promotionId);
        $this->assertSame('percentage_off', $result->rewardType);
    }

    public function test_promotion_with_only_an_end_bound_is_applied_before_it_ends(): void
    {
        Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Ends Later',
            'type' => 'percentage_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 10,
            'is_stackable' => true,
            'starts_at' => null,
            'ends_at' => now()->addDays(3),
        ]);

        $this->assertNotNull($this->resolver->resolve(
            tenantId: $this->tenant->id,
            productId: null,
            evaluatedAt: now(),
        ));

        // ...and is gone once that bound passes.
        $this->assertNull($this->resolver->resolve(
            tenantId: $this->tenant->id,
            productId: null,
            evaluatedAt: now()->addDays(10),
        ));
    }

    public function test_cross_tenant_promotion_is_not_resolved(): void
    {
        $otherTenant = Tenant::create([
            'code' => 'RSV_OTH_'.strtoupper(substr(md5(static::class), 0, 6)),
            'email' => 'rsv.oth.'.strtolower(substr(md5(static::class), 0, 6)).'@example.test',
            'phone' => '+8900000002',
            'is_active' => 1,
        ]);

        Promotion::create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Other Tenant Promo',
            'type' => 'percentage_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 10,
            'is_stackable' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
        ]);

        $result = $this->resolver->resolve(
            tenantId: $this->tenant->id,
            productId: null,
            evaluatedAt: now(),
        );

        $this->assertNull($result);
    }

    public function test_a_stale_foreign_reward_cannot_supply_the_discount_in_central_context(): void
    {
        $promotion = Promotion::create([
            'tenant_id' => $this->tenant->id, 'name' => 'Scoped sale', 'type' => 'percentage_discount',
            'status' => PromotionStatus::ACTIVE->value, 'priority' => 5, 'is_stackable' => false,
        ]);
        foreach ([[Tenant::factory()->create()->id, '80.00'], [$this->tenant->id, '10.00']] as [$owner, $amount]) {
            $promotion->rewards()->create([
                'tenant_id' => $owner, 'reward_type' => 'percentage_off', 'payload_json' => ['value' => $amount],
            ]);
        }

        $result = $this->resolver->resolve($this->tenant->id, null, now());
        self::assertSame(['value' => '10.00'], $result?->rewardPayload);
    }

    public function test_a_misassigned_product_rule_must_not_turn_into_an_unconditional_reward(): void
    {
        $promotion = Promotion::create([
            'tenant_id' => $this->tenant->id, 'name' => 'Restricted', 'type' => 'percentage_discount',
            'status' => PromotionStatus::ACTIVE->value, 'priority' => 5, 'is_stackable' => false,
        ]);
        $promotion->rules()->create([
            'tenant_id' => Tenant::factory()->create()->id,
            'condition_type' => 'product', 'payload_json' => ['product_ids' => [12]],
        ]);
        $promotion->rewards()->create([
            'tenant_id' => $this->tenant->id, 'reward_type' => 'percentage_off', 'payload_json' => ['value' => '10.00'],
        ]);

        $result = $this->resolver->resolve($this->tenant->id, 17, now());
        self::assertFalse($result?->eligible ?? false);
    }
}
