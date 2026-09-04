<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Modules\Order\App\Http\Controllers\User\OrderController;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout, US3 (REQ-079-008): the buyer has no direct
 * Order surface at all. `GET /api/user/v1/orders`, `GET /orders/{id}` and
 * `POST /orders/{id}/cancel` are gone; the buyer's only purchase surface is
 * Modules/Invoice's user endpoints, and cancellation moved to
 * `POST /invoices/{invoice}/orders/{order}/cancel`.
 *
 * The 404s asserted here must come from **routing** — no matching route —
 * not from a controller rejecting the request. An authenticated buyer is
 * used deliberately: if the route still existed behind `auth:user-api`, a
 * valid session would reach the controller and return 200, so a 404 here
 * can only mean the route is absent.
 */
class UserOrderRoutesRemovedTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->buyer = User::factory()->create(['tenant_id' => $this->tenant->id]);
    }

    public function test_user_orders_index_route_no_longer_exists(): void
    {
        $response = $this->actingAs($this->buyer, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/user/v1/orders');

        $response->assertNotFound();
    }

    public function test_user_order_show_route_no_longer_exists(): void
    {
        $response = $this->actingAs($this->buyer, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/user/v1/orders/1');

        $response->assertNotFound();
    }

    public function test_user_order_cancel_route_no_longer_exists(): void
    {
        $response = $this->actingAs($this->buyer, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->postJson('/api/user/v1/orders/1/cancel', ['reason' => 'changed my mind']);

        $response->assertNotFound();
    }

    /**
     * Asserted against the route table itself, so this fails loudly if the
     * buyer's Order read/cancel surface is ever reintroduced under a
     * different HTTP verb or name than the three probed above.
     *
     * Scoped to the exact URIs REQ-079-008 removed rather than to the whole
     * `api/user/v1/orders` prefix: other modules legitimately still expose
     * order-scoped buyer actions nested under that prefix
     * (`POST /orders/{order}/pay` from Modules/Payment, and OrderReturn's
     * `return-eligibility` / `returns` endpoints). Those are not the Order
     * module's own read/cancel surface and are out of this feature's scope.
     */
    public function test_the_order_read_and_cancel_routes_are_absent_from_the_route_table(): void
    {
        $registered = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route): array => ['uri' => $route->uri(), 'methods' => $route->methods()]);

        $removed = [
            ['GET', 'api/user/v1/orders'],
            ['GET', 'api/user/v1/orders/{id}'],
            ['GET', 'api/user/v1/orders/{order}'],
            ['POST', 'api/user/v1/orders/{id}/cancel'],
            ['POST', 'api/user/v1/orders/{order}/cancel'],
        ];

        foreach ($removed as [$method, $uri]) {
            $match = $registered->first(
                fn (array $route): bool => $route['uri'] === $uri && in_array($method, $route['methods'], true),
            );

            $this->assertNull($match, "{$method} {$uri} must no longer be registered (REQ-079-008).");
        }
    }

    /**
     * No buyer-facing route may resolve to Modules/Order's User controller
     * except `checkout` — a stronger, controller-level statement of
     * REQ-079-008 than matching on URI strings alone.
     */
    public function test_checkout_is_the_only_route_pointing_at_the_user_order_controller(): void
    {
        $actions = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route): string => (string) ($route->getAction('controller') ?? ''))
            ->filter(fn (string $action): bool => str_contains($action, OrderController::class))
            ->map(fn (string $action): string => str_contains($action, '@') ? explode('@', $action)[1] : $action)
            ->values()
            ->all();

        $this->assertSame(['checkout'], $actions);
    }

    /**
     * Checkout is the one thing the buyer-facing Order controller still
     * does, and it still resolves — the route removal must not have taken
     * the checkout entry point with it.
     */
    public function test_checkout_remains_the_only_user_facing_order_endpoint(): void
    {
        $this->assertTrue(
            method_exists(OrderController::class, 'checkout'),
            'User\OrderController::checkout() is the buyer\'s remaining Order entry point.',
        );

        foreach (['index', 'show', 'cancel'] as $removed) {
            $this->assertFalse(
                method_exists(OrderController::class, $removed),
                "User\\OrderController::{$removed}() must be removed (REQ-079-008).",
            );
        }

        // The checkout route itself is still registered and reachable.
        $checkoutRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => $route->uri() === 'api/user/v1/checkout')
            ->values();

        $this->assertCount(1, $checkoutRoutes);
        $this->assertContains('POST', $checkoutRoutes->first()->methods());
    }
}
