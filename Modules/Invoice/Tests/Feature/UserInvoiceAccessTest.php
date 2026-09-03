<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * T055 — a buyer sees only their own invoices; another user's invoice is
 * invisible via the user-scoped lookup (REQ-078-012).
 */
class UserInvoiceAccessTest extends TestCase
{
    use BuildsInvoiceFixtures;
    use RefreshDatabase;

    private InvoiceServiceInterface $invoices;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvoiceFixtures();
        $this->invoices = app(InvoiceServiceInterface::class);
    }

    public function test_owner_can_find_their_own_invoice(): void
    {
        $buyer = User::factory()->create();
        $order = $this->createPaidOrder('30.00', (int) $buyer->id);
        $this->createOrderItems($order, [['line_total' => '30.00']]);

        $invoice = $this->invoices->issueForOrders([$order->fresh()], (int) $buyer->id, 'idem-uia-001');

        $found = $this->invoices->findForUser((int) $buyer->id, $this->tenantId, (int) $invoice->id);

        $this->assertNotNull($found);
        $this->assertSame($invoice->id, $found->id);
    }

    public function test_a_different_user_cannot_find_another_buyers_invoice(): void
    {
        $buyer = User::factory()->create();
        $stranger = User::factory()->create();

        $order = $this->createPaidOrder('30.00', (int) $buyer->id);
        $this->createOrderItems($order, [['line_total' => '30.00']]);
        $invoice = $this->invoices->issueForOrders([$order->fresh()], (int) $buyer->id, 'idem-uia-002');

        $found = $this->invoices->findForUser((int) $stranger->id, $this->tenantId, (int) $invoice->id);

        $this->assertNull($found);
    }

    public function test_listing_only_returns_the_authenticated_buyers_invoices(): void
    {
        $buyer = User::factory()->create();
        $other = User::factory()->create();

        $orderA = $this->createPaidOrder('30.00', (int) $buyer->id);
        $this->createOrderItems($orderA, [['line_total' => '30.00']]);
        $this->invoices->issueForOrders([$orderA->fresh()], (int) $buyer->id, 'idem-uia-003a');

        $orderB = $this->createPaidOrder('40.00', (int) $other->id);
        $this->createOrderItems($orderB, [['line_total' => '40.00']]);
        $this->invoices->issueForOrders([$orderB->fresh()], (int) $other->id, 'idem-uia-003b');

        $paginator = $this->invoices->listForUser((int) $buyer->id, $this->tenantId);

        $this->assertCount(1, $paginator->items());
        $this->assertSame((int) $buyer->id, $paginator->items()[0]->user_id);
    }
}
