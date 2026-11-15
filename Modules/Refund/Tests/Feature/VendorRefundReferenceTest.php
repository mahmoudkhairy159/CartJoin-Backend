<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Models\Payment;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

class VendorRefundReferenceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Vendor $vendor;

    private VendorAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::factory()->create();
        $this->admin = VendorAdmin::factory()->forVendor($this->vendor->id)
            ->withPermissions(['refunds.show'])->create();
        $this->approve($this->tenant);
    }

    public function test_guests_cannot_read_refunds(): void
    {
        $refund = $this->refund($this->tenant, $this->vendor);

        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/refunds')->assertUnauthorized();
        $this->getJson('/api/vendor/v1/refunds/'.$refund->id)->assertUnauthorized();
    }

    public function test_show_permission_is_required(): void
    {
        $refund = $this->refund($this->tenant, $this->vendor);
        $admin = VendorAdmin::factory()->forVendor($this->vendor->id)->withPermissions([])->create();

        $this->actingAs($admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/refunds')->assertForbidden();
        $this->getJson('/api/vendor/v1/refunds/'.$refund->id)->assertForbidden();
    }

    public function test_show_includes_readable_references_and_preserves_redaction(): void
    {
        $refund = $this->refund($this->tenant, $this->vendor);

        $this->actingAs($this->admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/refunds/'.$refund->id)
            ->assertOk()
            ->assertJsonPath('data.order_id', $refund->order_id)
            ->assertJsonPath('data.payment_id', $refund->payment_id)
            ->assertJsonPath('data.order_number', $refund->order->order_number)
            ->assertJsonPath('data.payment_reference', $refund->payment->provider_transaction_id)
            ->assertJsonPath('data.vendor_amount', '25.00')
            ->assertJsonPath('data.items.0.product_name', 'Linen shirt')
            ->assertJsonMissingPath('data.reason')
            ->assertJsonMissingPath('data.failure_reason')
            ->assertJsonMissingPath('data.provider_refund_id');
    }

    public function test_list_includes_references_without_per_refund_queries(): void
    {
        $first = $this->refund($this->tenant, $this->vendor);
        $second = $this->refund($this->tenant, $this->vendor);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->actingAs($this->admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/refunds');
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $response->assertOk()->assertJsonPath('data.pagination.total', 2);
        $rows = collect($response->json('data.data'))->keyBy('id');
        foreach ([$first, $second] as $refund) {
            $this->assertSame($refund->order->order_number, $rows[$refund->id]['order_number']);
            $this->assertSame($refund->payment->provider_transaction_id, $rows[$refund->id]['payment_reference']);
        }
        foreach (['orders', 'payments'] as $table) {
            $this->assertCount(1, $queries->filter(fn (string $sql): bool => preg_match('/^select .* from ["`]'.$table.'["`] /', $sql) === 1));
        }
    }

    public function test_other_vendors_and_workspaces_are_excluded_from_list_and_show(): void
    {
        $otherVendor = Vendor::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $this->approve($otherTenant);
        $mine = $this->refund($this->tenant, $this->vendor);
        $theirs = $this->refund($this->tenant, $otherVendor);
        $elsewhere = $this->refund($otherTenant, $this->vendor);

        $this->actingAs($this->admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/refunds')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.id', $mine->id)
            ->assertJsonMissing(['order_number' => $theirs->order->order_number])
            ->assertJsonMissing(['payment_reference' => $elsewhere->payment->provider_transaction_id]);
        $this->getJson('/api/vendor/v1/refunds/'.$theirs->id)->assertNotFound();
        $this->getJson('/api/vendor/v1/refunds/'.$elsewhere->id)->assertNotFound();
    }

    public function test_missing_payment_and_missing_provider_reference_are_explicitly_null(): void
    {
        $refund = $this->refund($this->tenant, $this->vendor);
        $refund->payment->update(['provider_transaction_id' => null]);

        $this->actingAs($this->admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/refunds/'.$refund->id)
            ->assertOk()->assertJsonPath('data.payment_reference', null);

        $refund->update(['payment_id' => null]);
        $this->getJson('/api/vendor/v1/refunds/'.$refund->id)
            ->assertOk()->assertJsonPath('data.payment_id', null)->assertJsonPath('data.payment_reference', null);
        $this->getJson('/api/vendor/v1/refunds')
            ->assertOk()->assertJsonPath('data.data.0.payment_reference', null);
    }

    private function approve(Tenant $tenant): void
    {
        TenantVendor::create([
            'tenant_id' => $tenant->id,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED,
        ]);
    }

    private function refund(Tenant $tenant, Vendor $vendor): Refund
    {
        $order = Order::factory()->create([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'order_number' => 'SHOWCASE-001-'.uniqid(),
            'grand_total' => '25.00',
        ]);
        $payment = Payment::factory()->paid()->create([
            'tenant_id' => $tenant->id,
            'order_id' => $order->id,
            'amount' => '25.00',
            'provider_transaction_id' => 'TXN-'.$order->id,
        ]);
        $orderItem = OrderItem::factory()->create([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'order_id' => $order->id,
            'product_name' => 'Linen shirt',
            'variant_name' => 'Large navy',
            'sku' => 'SHIRT-NAVY-L',
            'quantity' => 1,
            'unit_price' => '25.00',
            'tax_amount' => '0.00',
            'line_total' => '25.00',
        ]);
        $refund = Refund::factory()->create([
            'tenant_id' => $tenant->id,
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'amount' => '25.00',
            'status' => 2,
        ]);
        RefundItem::create([
            'refund_id' => $refund->id,
            'order_item_id' => $orderItem->id,
            'quantity' => 1,
            'amount' => '25.00',
            'tax_amount' => '0.00',
        ]);

        return $refund->setRelation('order', $order)->setRelation('payment', $payment);
    }
}
