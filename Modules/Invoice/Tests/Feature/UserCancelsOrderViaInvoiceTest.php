<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout, US3 (REQ-079-008 / REQ-079-012):
 * `POST /api/user/v1/invoices/{invoice}/orders/{order}/cancel` is the
 * buyer's only order-level write, since there is no direct Order endpoint on
 * the `user-api` guard.
 *
 * Cancelling one vendor's order on a shared, multi-order invoice must leave
 * the sibling orders — and their portion of the invoice — untouched. Both a
 * cross-buyer invoice and a mismatched invoice/order pair return 404, never
 * 403, matching this codebase's ownership-check convention.
 */
class UserCancelsOrderViaInvoiceTest extends TestCase
{
    use BuildsInvoiceFixtures;
    use RefreshDatabase;

    private InvoiceServiceInterface $invoices;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvoiceFixtures();
        $this->invoices = app(InvoiceServiceInterface::class);
        $this->buyer = User::factory()->create(['tenant_id' => $this->tenantId]);

        // `tenancy.enabled` defaults to false, which makes
        // InitializeCurrentTenant bypass resolution entirely and leaves the
        // controller with no tenant context. These are HTTP tests of a
        // tenant-scoped buyer endpoint, so the real middleware has to run.
        // On the CUSTOMER surface the tenant comes from the authenticated
        // user's own claim; an `X-Tenant-ID` header that disagrees with that
        // claim is rejected outright.
        config(['tenancy.enabled' => true]);
    }

    public function test_cancellation_validates_the_reason_after_buyer_and_invoice_scope(): void
    {
        [$invoice, $orders] = $this->issuedInvoiceWithOrders(['30.00', '45.00']);
        $target = $orders[0];
        $url = "/api/user/v1/invoices/{$invoice->id}/orders/{$target->id}/cancel";
        $this->withHeader('X-Tenant-ID', (string) $this->tenantId);
        $other = User::factory()->create(['tenant_id' => $this->tenantId]);
        $this->actingAs($other, 'user-api')->postJson($url, ['reason' => ['bad']])->assertNotFound();
        $this->actingAs($this->buyer, 'user-api');
        foreach ([['bad'], str_repeat('a', 1001)] as $invalid) {
            $this->postJson($url, ['reason' => $invalid])->assertUnprocessable()
                ->assertJsonPath('success', false)->assertJsonValidationErrors('reason');
            self::assertSame(OrderStatus::PENDING, $target->fresh()->status);
        }

        $this->postJson($url)->assertOk()->assertJsonPath('data.status', OrderStatus::CANCELLED->value);
        self::assertSame(OrderStatus::PENDING, $orders[1]->fresh()->status);
    }

    public function test_an_order_with_an_inconsistent_buyer_cannot_be_cancelled_through_the_invoice(): void
    {
        [$invoice, $orders] = $this->issuedInvoiceWithOrders(['30.00', '45.00']);
        $other = User::factory()->create(['tenant_id' => $this->tenantId]);
        $target = $orders[0];
        $target->forceFill(['user_id' => $other->id])->save();
        $this->actingAs($this->buyer, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson("/api/user/v1/invoices/{$invoice->id}/orders/{$target->id}/cancel", ['reason' => 'Changed my mind'])
            ->assertNotFound();
        $this->assertSame($target->status, $target->fresh()->status);
    }

    public function test_cancelling_one_order_leaves_its_siblings_and_the_invoice_untouched(): void
    {
        [$invoice, $orders] = $this->issuedInvoiceWithOrders(['30.00', '45.00', '25.00']);
        [$target, $siblingA, $siblingB] = $orders;

        $invoiceTotalBefore = (string) $invoice->grand_total;

        $response = $this->actingAs($this->buyer, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson(
                "/api/user/v1/invoices/{$invoice->id}/orders/{$target->id}/cancel",
                ['reason' => 'Changed my mind about this vendor.'],
            );

        $response->assertOk();
        $response->assertJsonPath('data.id', (int) $target->id);
        $response->assertJsonPath('data.status', OrderStatus::CANCELLED->value);

        // The targeted order is cancelled …
        $this->assertSame(OrderStatus::CANCELLED, $target->fresh()->status);

        // … and its siblings are untouched.
        $this->assertSame(OrderStatus::PENDING, $siblingA->fresh()->status);
        $this->assertSame(OrderStatus::PENDING, $siblingB->fresh()->status);

        // The shared invoice keeps its own total and status: a single
        // cancelled child does not rewrite the umbrella document (a credit
        // note is the mechanism for that, once a refund settles).
        $fresh = $invoice->fresh();
        $this->assertSame($invoiceTotalBefore, (string) $fresh->grand_total);
        $this->assertSame(InvoiceStatus::ISSUED, $fresh->status);

        // All three orders still hang off the invoice — cancelling detaches
        // nothing.
        $this->assertSame(3, Order::where('invoice_id', $invoice->id)->count());
    }

    public function test_cancelling_every_order_one_by_one_still_never_touches_the_invoice_total(): void
    {
        [$invoice, $orders] = $this->issuedInvoiceWithOrders(['10.00', '20.00']);
        $totalBefore = (string) $invoice->grand_total;

        foreach ($orders as $order) {
            $this->actingAs($this->buyer, 'user-api')
                ->withHeader('X-Tenant-ID', (string) $this->tenantId)
                ->postJson("/api/user/v1/invoices/{$invoice->id}/orders/{$order->id}/cancel", ['reason' => 'no longer needed'])
                ->assertOk();
        }

        foreach ($orders as $order) {
            $this->assertSame(OrderStatus::CANCELLED, $order->fresh()->status);
        }

        $this->assertSame($totalBefore, (string) $invoice->fresh()->grand_total);
    }

    /**
     * A mismatched pair — a real invoice and a real order that belong to the
     * same buyer but not to each other — must 404, not cancel.
     */
    public function test_an_order_that_does_not_belong_to_the_invoice_returns_404(): void
    {
        [$invoice] = $this->issuedInvoiceWithOrders(['30.00']);
        [, $otherOrders] = $this->issuedInvoiceWithOrders(['40.00']);
        $foreignOrder = $otherOrders[0];

        $response = $this->actingAs($this->buyer, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson("/api/user/v1/invoices/{$invoice->id}/orders/{$foreignOrder->id}/cancel", ['reason' => 'x']);

        $response->assertNotFound();
        $this->assertSame(OrderStatus::PENDING, $foreignOrder->fresh()->status);
    }

    /**
     * Another buyer's invoice is invisible: 404, never 403 — so the endpoint
     * cannot be used to probe which invoice ids exist.
     */
    public function test_another_buyers_invoice_returns_404(): void
    {
        [$invoice, $orders] = $this->issuedInvoiceWithOrders(['30.00']);

        $stranger = User::factory()->create(['tenant_id' => $this->tenantId]);

        $response = $this->actingAs($stranger, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson("/api/user/v1/invoices/{$invoice->id}/orders/{$orders[0]->id}/cancel", ['reason' => 'x']);

        $response->assertNotFound();
        $this->assertSame(OrderStatus::PENDING, $orders[0]->fresh()->status);
    }

    /**
     * Cross-tenant access is a 404 too (Principle I) — an invoice belonging
     * to another tenant must not be reachable even by its own buyer through
     * the wrong tenant workspace.
     */
    public function test_an_invoice_from_another_tenant_returns_404(): void
    {
        [$invoice, $orders] = $this->issuedInvoiceWithOrders(['30.00']);

        $otherTenant = Tenant::factory()->create();

        $response = $this->actingAs($this->buyer, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $otherTenant->id)
            ->postJson("/api/user/v1/invoices/{$invoice->id}/orders/{$orders[0]->id}/cancel", ['reason' => 'x']);

        $response->assertNotFound();
        $this->assertSame(OrderStatus::PENDING, $orders[0]->fresh()->status);
    }

    public function test_the_endpoint_requires_authentication(): void
    {
        [$invoice, $orders] = $this->issuedInvoiceWithOrders(['30.00']);

        $this->withHeader('X-Tenant-ID', (string) $this->tenantId)
            ->postJson("/api/user/v1/invoices/{$invoice->id}/orders/{$orders[0]->id}/cancel", ['reason' => 'x'])
            ->assertUnauthorized();
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    /**
     * An issued (unpaid) umbrella invoice over N pending orders — the state
     * a multi-vendor checkout leaves behind, and the one from which a buyer
     * may still cancel a single vendor's order.
     *
     * @param  list<string>  $grandTotals
     * @return array{0: Invoice, 1: list<Order>}
     */
    private function issuedInvoiceWithOrders(array $grandTotals): array
    {
        $orders = [];

        foreach ($grandTotals as $index => $grandTotal) {
            $order = Order::factory()->create([
                'tenant_id' => $this->tenantId,
                'user_id' => $this->buyer->id,
                'grand_total' => $grandTotal,
                'subtotal' => $grandTotal,
                'discount_total' => '0.00',
                'tax_total' => '0.00',
                'shipping_total' => '0.00',
                'status' => OrderStatus::PENDING->value,
            ]);

            $this->createOrderItems($order, [['line_total' => $grandTotal, 'vendor_id' => $index + 1]]);

            $orders[] = $order->fresh();
        }

        $invoice = $this->invoices->issueForOrders(
            $orders,
            (int) $this->buyer->id,
            'idem-cancel-via-invoice-'.uniqid(),
        );
        $invoice = $this->invoices->finalize($invoice);

        return [$invoice->fresh(), $orders];
    }
}
