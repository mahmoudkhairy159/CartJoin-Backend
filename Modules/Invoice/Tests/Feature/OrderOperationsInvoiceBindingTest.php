<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Contracts\OrderOperationsPlacementInterface;
use Modules\Order\App\Contracts\OrderOperationsReadInterface;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Tests\TestCase;

final class OrderOperationsInvoiceBindingTest extends TestCase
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

    public function test_actual_issuance_binds_children_for_invoice_capture_and_replay_is_idempotent(): void
    {
        [$first,$second,$invoice] = DB::transaction(function (): array {
            $first = $this->order('60.00');
            $second = $this->order('40.00');
            $invoice = app(InvoiceServiceInterface::class)->issueForOrders([$first, $second], (int) $this->buyer->id, 'ops-binding-original');

            return [$first, $second, $invoice];
        });
        foreach ([$first, $second] as $order) {
            $this->assertDatabaseHas('order_operations_invoice_bindings', ['tenant_id' => $this->tenant->id,
                'order_id' => $order->id, 'invoice_id' => $invoice->id, 'is_proven' => 1]);
        }
        Payment::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => null, 'invoice_id' => $invoice->id,
            'currency_id' => $this->currency->id, 'amount' => '100.00', 'status' => PaymentStatus::PAID,
            'paid_at' => now(), 'metadata' => ['is_test' => true]]);
        $rows = app(OrderOperationsReadInterface::class)->forOrders((int) $this->tenant->id,
            [(int) $first->id, (int) $second->id], CarbonImmutable::now('UTC')->addSecond());
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertTrue($row['is_test']);
        }
        app(InvoiceServiceInterface::class)->issueForOrders([$first->fresh(), $second->fresh()], (int) $this->buyer->id, 'ops-binding-original');
        $this->assertDatabaseCount('order_operations_invoice_bindings', 2);
    }

    public function test_binding_failure_rolls_back_invoice_and_all_parent_links(): void
    {
        $order = $this->order('100.00');
        $source = \Mockery::mock(OrderOperationsPlacementInterface::class);
        $source->shouldReceive('bindInvoice')->once()->andThrow(new \RuntimeException('controlled operations binding failure'));
        $this->app->instance(OrderOperationsPlacementInterface::class, $source);
        try {
            app(InvoiceServiceInterface::class)->issueForOrders([$order], (int) $this->buyer->id, 'ops-binding-rollback');
            $this->fail('Expected binding failure.');
        } catch (\RuntimeException $error) {
            $this->assertSame('controlled operations binding failure', $error->getMessage());
        }
        $this->assertNull($order->fresh()->invoice_id);
        $this->assertDatabaseCount('order_operations_invoice_bindings', 0);
        $this->assertSame(0, Invoice::query()->count());
    }

    private function order(string $amount): Order
    {
        return Order::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $this->buyer->id,
            'currency_id' => $this->currency->id, 'subtotal' => $amount, 'grand_total' => $amount]);
    }
}
