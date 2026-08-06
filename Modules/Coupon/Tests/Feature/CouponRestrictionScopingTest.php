<?php

declare(strict_types=1);

namespace Modules\Coupon\Tests\Feature;

use Illuminate\Support\Facades\DB;

/**
 * A coupon may only be restricted to products and categories its OWN tenant
 * owns. An unscoped `exists:` rule would let a tenant admin pin a coupon to a
 * competitor's catalogue — the same cross-tenant linkage hole Faqs closed in
 * 039-faqs-audit (REQ-039-001).
 */
class CouponRestrictionScopingTest extends CouponTestCase
{
    private function makeProduct(int $tenantId): int
    {
        return DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'sku' => 'SKU-'.$tenantId.'-'.random_int(1000, 9999),
            'slug' => 'product-'.$tenantId.'-'.random_int(1000, 9999),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeCategory(int $tenantId): int
    {
        return DB::table('categories')->insertGetId([
            'tenant_id' => $tenantId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_a_coupon_can_be_restricted_to_its_own_tenants_product(): void
    {
        $productId = $this->makeProduct($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload([
                'product_ids' => [$productId],
            ]))
            ->assertCreated();

        $this->assertDatabaseHas('coupon_products', ['product_id' => $productId]);
    }

    public function test_a_coupon_cannot_be_restricted_to_another_tenants_product(): void
    {
        $foreignProductId = $this->makeProduct($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload([
                'product_ids' => [$foreignProductId],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['product_ids.0']);

        $this->assertDatabaseMissing('coupon_products', ['product_id' => $foreignProductId]);
    }

    public function test_a_coupon_cannot_be_restricted_to_another_tenants_category(): void
    {
        $foreignCategoryId = $this->makeCategory($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload([
                'category_ids' => [$foreignCategoryId],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['category_ids.0']);
    }

    public function test_updating_cannot_introduce_another_tenants_product(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id);
        $foreignProductId = $this->makeProduct($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/coupons/'.$coupon->id, [
                'product_ids' => [$foreignProductId],
            ])
            ->assertStatus(422);
    }

    /**
     * Restrictions are replaced wholesale when the key is sent, and left
     * alone when it is omitted.
     */
    public function test_omitting_the_restriction_keys_leaves_existing_restrictions_intact(): void
    {
        $productId = $this->makeProduct($this->tenantA->id);
        $coupon = $this->makeCoupon($this->tenantA->id);

        DB::table('coupon_products')->insert(['coupon_id' => $coupon->id, 'product_id' => $productId]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/coupons/'.$coupon->id, ['value' => 20])
            ->assertOk();

        $this->assertDatabaseHas('coupon_products', [
            'coupon_id' => $coupon->id,
            'product_id' => $productId,
        ]);
    }

    public function test_sending_an_empty_restriction_array_clears_the_restrictions(): void
    {
        $productId = $this->makeProduct($this->tenantA->id);
        $coupon = $this->makeCoupon($this->tenantA->id);

        DB::table('coupon_products')->insert(['coupon_id' => $coupon->id, 'product_id' => $productId]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/coupons/'.$coupon->id, ['product_ids' => []])
            ->assertOk();

        $this->assertDatabaseMissing('coupon_products', ['coupon_id' => $coupon->id]);
    }

    // ─── Audit stamping ──────────────────────────────────────────────────

    /**
     * `coupons.created_by`/`updated_by` were dead columns until the model
     * adopted TracksUserActionsTrait.
     */
    public function test_creating_a_coupon_stamps_the_acting_tenant_admin(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/coupons', $this->couponPayload())
            ->assertCreated();

        $this->assertDatabaseHas('coupons', [
            'code' => 'SAVE10',
            'created_by_id' => $this->tenantAdminA->id,
            'updated_by_id' => $this->tenantAdminA->id,
        ]);
    }

    public function test_updating_a_coupon_stamps_the_acting_tenant_admin(): void
    {
        $coupon = $this->makeCoupon($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/coupons/'.$coupon->id, ['value' => 30])
            ->assertOk();

        $this->assertDatabaseHas('coupons', [
            'id' => $coupon->id,
            'updated_by_id' => $this->tenantAdminA->id,
        ]);
    }
}
