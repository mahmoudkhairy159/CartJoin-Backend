<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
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
 * Checkout has since moved out of this module too: `POST /api/user/v1/checkout`
 * is now served by `Modules\Invoice\App\Http\Controllers\User\CheckoutController`,
 * so Modules/Order registers **no buyer routes whatsoever** and its
 * `routes/user-api.php` file is deleted. The assertions below therefore
 * cover both statements: the removed read/cancel URIs stay absent, and no
 * route anywhere resolves to a `Modules\Order\...\Controllers\User\*` class.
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
     * The strongest form of REQ-079-008: no route anywhere resolves to a
     * buyer-facing controller inside Modules/Order. Since checkout moved to
     * Modules/Invoice, the module has no `Http\Controllers\User` namespace
     * left at all, so the expected count is zero.
     */
    public function test_no_route_resolves_to_a_buyer_facing_order_controller(): void
    {
        $actions = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route): string => (string) ($route->getAction('controller') ?? ''))
            ->filter(fn (string $action): bool => str_contains(
                $action,
                'Modules\\Order\\App\\Http\\Controllers\\User',
            ))
            ->values()
            ->all();

        $this->assertSame([], $actions);
    }

    /**
     * Checkout must still be reachable — the route removal must not have
     * taken the buyer's entry point with it. It now lives on Modules/Invoice.
     */
    public function test_checkout_is_registered_and_served_by_the_invoice_module(): void
    {
        $checkoutRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => $route->uri() === 'api/user/v1/checkout')
            ->values();

        $this->assertCount(1, $checkoutRoutes);

        $route = $checkoutRoutes->first();
        $this->assertContains('POST', $route->methods());
        $this->assertStringContainsString(
            'Modules\\Invoice\\App\\Http\\Controllers\\User\\CheckoutController',
            (string) $route->getAction('controller'),
        );
    }
}
