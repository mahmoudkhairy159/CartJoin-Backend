<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\Tests\Feature;

use Modules\Order\App\Enums\ShippingStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Enums\OrderStatusCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\RecommendationEngine\App\Services\RecommendationService;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * US7 — personalized (content-based, single-tenant). Covers taste-profile
 * building from the buyer's own order history and the no-cross-tenant rule.
 *
 * Per project policy, tests are written but NOT executed without confirmation.
 */
final class PersonalizedTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_receives_products_in_their_purchased_categories(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $tenant->id]);

        // Category 10, products purchased by the user.
        $bought = $this->publishedProduct($tenant->id);
        $this->attachCategory($bought->id, 10);

        // A candidate in the same category, not yet purchased.
        $candidate = $this->publishedProduct($tenant->id);
        $this->attachCategory($candidate->id, 10);

        // A product in a different category — should not surface for this taste profile.
        $other = $this->publishedProduct($tenant->id);
        $this->attachCategory($other->id, 99);

        $this->createPaidOrder($tenant->id, $user->id, [$bought->id]);

        $service = app(RecommendationService::class);
        $ids = $service->personalized($user->id, $tenant->id)->pluck('id');

        $this->assertContains($candidate->id, $ids);
        $this->assertNotContains($bought->id, $ids, 'already-purchased products must be excluded');
        $this->assertNotContains($other->id, $ids);
    }

    public function test_no_cross_tenant_signal_leakage(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $userA = User::factory()->create(['tenant_id' => $tenantA->id]);

        $boughtInA = $this->publishedProduct($tenantA->id);
        $this->attachCategory($boughtInA->id, 10);

        // Product exists only in tenant B.
        $productB = $this->publishedProduct($tenantB->id);
        $this->attachCategory($productB->id, 10);

        $this->createPaidOrder($tenantA->id, $userA->id, [$boughtInA->id]);

        $service = app(RecommendationService::class);
        $ids = $service->personalized($userA->id, $tenantA->id)->pluck('id');

        $this->assertNotContains($productB->id, $ids, 'tenant-B product must never leak into tenant-A personalization');
    }

    private function publishedProduct(int $tenantId): Product
    {
        $product = Product::factory()->create([
            'tenant_id' => $tenantId,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now()->subDay(),
            'vendor_id' => null,
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $product->id, 'tenant_id' => $tenantId,
            'sku' => 'pz-'.$product->id, 'price' => 5.00, 'is_active' => 1, 'sort_order' => 1,
        ]);

        $inventory = app(InventoryServiceInterface::class);
        $location = $inventory->getDefaultLocation($tenantId);
        $inventory->getOrCreateBalance($variantId, (int) $location->id, $tenantId)->update(['on_hand' => 5]);

        return $product->fresh();
    }

    private function attachCategory(int $productId, int $categoryId): void
    {
        DB::table('product_category')->insert([
            'product_id' => $productId, 'category_id' => $categoryId, 'is_primary' => 1,
        ]);
    }

    private function createPaidOrder(int $tenantId, int $userId, array $productIds): void
    {
        $currencyId = DB::table('currencies')->value('id') ?? 1;

        $orderId = DB::table('orders')->insertGetId([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'order_number' => 'ORD-'.$tenantId.'-'.uniqid(),
            'status' => OrderStatusCode::DELIVERED->value,
            'currency_id' => $currencyId,
            'payment_status' => PaymentStatusCode::PAID->value,
            'shipping_status' => ShippingStatusCode::DELIVERED->value,
            'subtotal' => count($productIds) * 5,
            'grand_total' => count($productIds) * 5,
            // NOT NULL with no default on a raw insert.
            'payable_total' => count($productIds) * 5,
            'placed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($productIds as $pid) {
            DB::table('order_items')->insert([
                'order_id' => $orderId, 'tenant_id' => $tenantId,
                'product_id' => $pid, 'variant_id' => null,
                'product_name' => 'p'.$pid, 'quantity' => 1,
                'unit_price' => 5, 'line_total' => 5,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
