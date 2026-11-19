<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Contracts\CohortPurchasePlacementInterface;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Tests\TestCase;

final class CohortInvoicePlacementTest extends TestCase
{
    use ActsWithinTenantContext;
    use RefreshDatabase;

    private Tenant $tenant;

    private User $buyer;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->tenantInContext();
        $this->buyer = User::factory()->create();
        $this->currency = Currency::factory()->create();
    }

    public function test_real_invoice_issuance_retains_one_group_link_for_each_child_and_replay_adds_none(): void
    {
        $first = $this->order('60.00');
        $second = $this->order('40.00');
        $service = app(InvoiceServiceInterface::class);
        $invoice = $service->issueForOrders([$first, $second], (int) $this->buyer->id, 'cohort-actual-issuance');
        $this->assertSame(2, $invoice->orders()->count());
        foreach ([$first, $second] as $order) {
            $this->assertDatabaseHas('cohort_order_invoice_links', ['tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'invoice_id' => $invoice->id]);
            $this->assertDatabaseHas('cohort_order_identities', ['order_id' => $order->id, 'invoice_id' => null]);
        }
        $replay = $service->issueForOrders([$first->fresh(), $second->fresh()], (int) $this->buyer->id, 'cohort-actual-issuance');
        $this->assertSame($invoice->id, $replay->id);
        $this->assertSame(2, DB::table('cohort_order_invoice_links')->count());
    }

    public function test_retained_group_link_failure_rolls_back_invoice_and_order_link(): void
    {
        $order = $this->order('100.00');
        $placement = \Mockery::mock(CohortPurchasePlacementInterface::class);
        $placement->shouldReceive('attachInvoice')->once()->andThrow(new \RuntimeException('controlled receipt failure'));
        $this->app->instance(CohortPurchasePlacementInterface::class, $placement);
        try {
            app(InvoiceServiceInterface::class)->issueForOrders([$order], (int) $this->buyer->id, 'cohort-rollback');
            $this->fail('Expected receipt failure.');
        } catch (\RuntimeException $error) {
            $this->assertSame('controlled receipt failure', $error->getMessage());
        }
        $this->assertNull($order->fresh()->invoice_id);
        $this->assertSame(0, Invoice::query()->count());
        $this->assertSame(0, DB::table('cohort_order_invoice_links')->count());
    }

    public function test_mixed_tenant_buyer_or_currency_is_rejected_before_issuance(): void
    {
        $first = $this->order('60.00');
        foreach (['tenant_id', 'user_id', 'currency_id'] as $field) {
            $second = $this->order('40.00');
            $second->setAttribute($field, ((int) $first->{$field}) + 1000);
            try {
                app(InvoiceServiceInterface::class)->issueForOrders([$first, $second], (int) $this->buyer->id, 'cohort-reject-'.$field);
                $this->fail('Expected mixed-scope invoice rejection.');
            } catch (\InvalidArgumentException $error) {
                $this->assertStringContainsString('tenant, buyer and currency', $error->getMessage());
            }
        }
        $this->assertSame(0, Invoice::query()->count());
    }

    private function order(string $amount): Order
    {
        return Order::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $this->buyer->id,
            'currency_id' => $this->currency->id, 'subtotal' => $amount, 'grand_total' => $amount]);
    }
}
