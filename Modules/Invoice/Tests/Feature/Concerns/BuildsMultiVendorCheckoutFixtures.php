<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature\Concerns;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Cart\App\Contracts\ShippingEstimatorInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Invoice\App\Contracts\CheckoutServiceInterface;
use Modules\Invoice\App\DTOs\CheckoutResult;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\TenantVendor;

/**
 * Shared fixtures for the 079-multi-vendor-checkout feature tests that drive
 * the real `CheckoutService` end to end (mirrors Cart's
 * `Tests\Concerns\CreatesActiveVariant` and Invoice's `BuildsInvoiceFixtures`).
 *
 * Two things here are load-bearing and easy to get wrong:
 *
 *  - **Tenant context must be initialised.** `CustomBaseRepository`'s tenant
 *    predicate fails *closed* (`where 1 = 0`) when no context is resolved, so
 *    the repository writes inside `PaymentService` silently find nothing and
 *    blow up. Production always runs checkout with a resolved tenant.
 *  - **An active gateway must exist.** `CheckoutService::initiatePayment()`
 *    only catches `BindingResolutionException`, so a `RuntimeException` from
 *    `PaymentService` ("No active payment gateway configured for this
 *    tenant") escapes the checkout transaction and rolls the whole checkout
 *    back. Configuring COD keeps these tests on the realistic path.
 */
trait BuildsMultiVendorCheckoutFixtures
{
    protected Tenant $tenant;

    protected int $tenantId;

    protected User $user;

    use BuildsCheckoutReference;

    protected int $userId;

    protected function setUpCheckoutFixtures(): void
    {
        $this->mock(ShippingEstimatorInterface::class)
            ->shouldReceive('estimate')->andReturn([['id' => 1, 'cost' => '0.00']]);

        $this->tenant = Tenant::factory()->create();
        $this->tenantId = (int) $this->tenant->id;

        $this->user = User::factory()->create(['tenant_id' => $this->tenantId]);
        $this->userId = (int) $this->user->id;

        app(TenantContextInterface::class)->initialize(
            $this->tenant,
            Surface::CUSTOMER,
            Origin::UNIT_OF_WORK,
        );

        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);
    }

    /**
     * @param  int|null  $vendorId  Null models a tenant-owned (first-party)
     *                              product — its own grouping key in
     *                              `OrderGroupingService`.
     */
    protected function createActiveVariant(?int $vendorId = null): ProductVariant
    {
        if ($vendorId !== null) {
            TenantVendor::firstOrCreate(['tenant_id' => $this->tenantId, 'vendor_id' => $vendorId], ['status' => 2]);
        }
        $product = Product::factory()->create([
            'tenant_id' => $this->tenantId,
            'status' => ProductStatus::ACTIVE,
            'vendor_id' => $vendorId,
            'published_at' => now()->subMinute(),
        ]);

        return ProductVariant::factory()->create([
            'product_id' => $product->id,
            'tenant_id' => $this->tenantId,
            'is_active' => 1,
        ]);
    }

    protected function createCart(): Cart
    {
        return Cart::create([
            'tenant_id' => $this->tenantId,
            'user_id' => $this->userId,
            'currency_id' => 1,
            'subtotal' => '0.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'grand_total' => '0.00',
            'expires_at' => now()->addDays(7),
        ]);
    }

    protected function addCartItem(Cart $cart, ProductVariant $variant, int $qty, string $unitPrice): CartItem
    {
        $variant->update(['price' => $unitPrice]);

        return CartItem::create([
            'cart_id' => $cart->id,
            'tenant_id' => $this->tenantId,
            'variant_id' => $variant->id,
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'line_total' => bcmul($unitPrice, (string) $qty, 2),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function validCheckoutData(bool $draft = false): array
    {
        $address = [
            'first_name' => 'John',
            'last_name' => 'Doe',
            'phone' => '+1234567890',
            'address_line_1' => '123 Main St',
            'address_line_2' => '',
            'city' => 'Cairo',
            'state' => 'Cairo',
            'country' => 'EG',
            'postal_code' => '12345',
        ];

        return [
            ...($draft ? [] : $this->checkoutReference()),
            'shipping_method_id' => 1,
            'shipping_address' => $address,
            'billing_address' => $address,
        ];
    }

    /**
     * Run a checkout for this fixture's user/tenant.
     *
     * The service is resolved *per call* on purpose: CheckoutService takes
     * InventoryServiceInterface through its constructor, so a test that
     * rebinds the inventory double between attempts needs a fresh instance
     * for the new double to take effect.
     */
    protected function runCheckout(string $idempotencyKey): CheckoutResult
    {
        return $this->app->make(CheckoutServiceInterface::class)->checkout(
            $this->userId,
            $this->tenantId,
            $idempotencyKey,
            $this->validCheckoutData(),
        );
    }

    /**
     * The umbrella invoice produced by one checkout. `checkout()` returns a
     * `CheckoutResult` DTO; unwrapping it in one place keeps the tests
     * reading as statements about the invoice rather than about the DTO.
     */
    protected function checkoutInvoice(string $idempotencyKey): Invoice
    {
        return $this->runCheckout($idempotencyKey)->invoice;
    }

    /**
     * Bind an inventory double for the whole checkout.
     *
     * `$failOnVariantId` makes `reserve()` throw for exactly one variant,
     * which is how `CheckoutAtomicityTest` simulates a mid-checkout failure
     * on the *second* vendor group.
     */
    protected function bindInventoryDouble(?int $failOnVariantId = null): void
    {
        $this->app->instance(
            InventoryServiceInterface::class,
            $this->inventoryDouble($failOnVariantId),
        );
    }

    protected function inventoryDouble(?int $failOnVariantId = null): InventoryServiceInterface
    {
        return new class($failOnVariantId) implements InventoryServiceInterface
        {
            public function __construct(private readonly ?int $failOnVariantId) {}

            public function reserve(int $variantId, int $qty, Model $referenceable, int $tenantId, ?int $locationId = null): InventoryReservation
            {
                if ($this->failOnVariantId !== null && $variantId === $this->failOnVariantId) {
                    throw new InsufficientStockException($variantId, $qty, 0);
                }

                // Deliberately NOT persisted: CheckoutService discards this
                // return value, and writing a row would require a real
                // InventoryLocation for the NOT NULL
                // inventory_reservations.location_id.
                return new InventoryReservation([
                    'tenant_id' => $tenantId,
                    'variant_id' => $variantId,
                    'quantity' => $qty,
                    'referenceable_type' => $referenceable->getMorphClass(),
                    'referenceable_id' => $referenceable->id,
                    'status' => InventoryReservationStatus::ACTIVE,
                ]);
            }

            public function releaseReservation(InventoryReservation|int $reservation): void {}

            public function confirmReservation(InventoryReservation $reservation): void {}

            public function compensateConfirmedReservation(InventoryReservation $reservation, string $operationKey, ?int $quantity = null): int
            {
                return $quantity ?? $reservation->quantity;
            }

            public function getDefaultLocation(int $tenantId, ?int $locationId = null): InventoryLocation
            {
                return new InventoryLocation;
            }

            public function getOrCreateBalance(int $variantId, int $locationId, int $tenantId): InventoryBalance
            {
                return new InventoryBalance;
            }

            public function initBalance(Model $variant, ?int $locationId = null, ?int $tenantId = null): InventoryBalance
            {
                return new InventoryBalance;
            }

            /**
             * Null keeps CartService::validate() failing open — no stock
             * issue is raised, so validation never blocks these checkouts.
             */
            public function getBalance(int $variantId, int $tenantId, ?int $locationId = null): ?InventoryBalance
            {
                return null;
            }

            public function getLowStockItems(int $tenantId): Collection
            {
                return collect();
            }

            public function restock(
                int $variantId,
                int $qty,
                Model $referenceable,
                int $tenantId,
                ?int $locationId = null,
                ?string $reason = null,
            ): void {}

            public function applyAdjustment(InventoryAdjustment $adjustment): void {}

            public function transfer(int $variantId, int $fromLocationId, int $toLocationId, int $qty, int $tenantId): void {}

            public function releaseExpiredReservations(): void {}
        };
    }

    /**
     * bcmath sum of a set of orders' `grand_total`s, as an exact decimal
     * string — never a float (project money convention).
     *
     * @param  iterable<Order>  $orders
     */
    protected function sumGrandTotals(iterable $orders): string
    {
        $sum = '0.00';

        foreach ($orders as $order) {
            $sum = bcadd($sum, (string) $order->grand_total, 2);
        }

        return $sum;
    }
}
