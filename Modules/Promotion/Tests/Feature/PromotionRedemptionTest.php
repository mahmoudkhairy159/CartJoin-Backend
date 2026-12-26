<?php

declare(strict_types=1);

namespace Modules\Promotion\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Models\Promotion;
use Modules\Promotion\App\Models\PromotionRedemption;
use Modules\Promotion\App\Services\PromotionService;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * US6 — Redemption tracking: ensure recordRedemption() persists correctly.
 */
class PromotionRedemptionTest extends TestCase
{
    use RefreshDatabase;

    private PromotionService $service;

    private Tenant $tenant;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtoupper(substr(md5(static::class), 0, 6));

        $this->tenant = Tenant::create([
            'code' => 'RDM_'.$suffix,
            'email' => 'rdm-'.strtolower($suffix).'@example.test',
            'phone' => '+8600000001',
            'is_active' => 1,
        ]);

        $this->customer = User::create([
            'name' => 'Redemption Customer',
            'email' => 'rdm.customer.'.strtolower($suffix).'@example.test',
            'phone' => '+8600000002',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenant->id,
        ]);

        // Instantiate service manually for unit-level redemption test.
        // The repository is resolved via the container.
        $this->service = app(PromotionService::class);
    }

    public function test_record_redemption_persists_correct_row(): void
    {
        $promotion = Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Redemption Promo',
            'type' => 'percentage_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 10,
            'is_stackable' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
        ]);

        $redemption = $this->service->recordRedemption([
            'tenant_id' => $this->tenant->id,
            'promotion_id' => $promotion->id,
            'user_id' => $this->customer->id,
            'order_id' => 1001,
            'discount_amount' => '15.00',
        ]);

        $this->assertInstanceOf(PromotionRedemption::class, $redemption);

        $this->assertDatabaseHas('promotion_redemptions', [
            'tenant_id' => $this->tenant->id,
            'promotion_id' => $promotion->id,
            'user_id' => $this->customer->id,
            'order_id' => 1001,
            'discount_amount' => '15.00',
        ]);
    }

    /**
     * REQ-046-006 wants one redemption row per applied promotion per order —
     * a replayed order confirmation must not double-count the discount.
     */
    public function test_record_redemption_is_idempotent_per_order(): void
    {
        $promotion = Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Idempotent Promo',
            'type' => 'percentage_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 0,
            'is_stackable' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
        ]);

        $payload = [
            'tenant_id' => $this->tenant->id,
            'promotion_id' => $promotion->id,
            'user_id' => $this->customer->id,
            'order_id' => 2001,
            'discount_amount' => '12.50',
        ];

        $first = $this->service->recordRedemption($payload);
        $second = $this->service->recordRedemption($payload);

        $this->assertSame($first->id, $second->id);
        $payload['order_id'] = '2001';
        $this->assertSame($first->id, $this->service->recordRedemption($payload)->id);
        $this->assertSame(1, PromotionRedemption::where('order_id', 2001)->count());
    }

    public function test_record_redemption_stores_bcmath_safe_amount(): void
    {
        $promotion = Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Bcmath Promo',
            'type' => 'fixed_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 0,
            'is_stackable' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
        ]);

        $this->service->recordRedemption([
            'tenant_id' => $this->tenant->id,
            'promotion_id' => $promotion->id,
            'user_id' => $this->customer->id,
            'order_id' => 1002,
            'discount_amount' => '99.99',
        ]);

        $redemption = PromotionRedemption::firstWhere('order_id', 1002);
        $this->assertSame('99.99', (string) $redemption->discount_amount);
    }
}
