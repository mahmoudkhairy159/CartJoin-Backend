<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class OrderPaymentTraceTest extends TestCase
{
    use RefreshDatabase;

    private const TENANT_PAYMENTS = '/api/tenant/v1/payments';

    private const ADMIN_PAYMENTS = '/api/admin/v1/payments';

    private const USER_PAYMENTS = '/api/user/v1/payments';

    private Tenant $tenant;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenancy.enabled' => true]);
        Http::preventStrayRequests();
        $this->tenant = Tenant::factory()->create();
        $this->currency = Currency::factory()->usd()->create();
    }

    public function test_staff_payment_permissions_and_valid_order_id_are_required(): void
    {
        $this->getJson(self::TENANT_PAYMENTS.'?orderId=1')->assertUnauthorized();
        $this->getJson(self::ADMIN_PAYMENTS.'?orderId=1')->assertUnauthorized();

        $this->actingAs($this->tenantStaff($this->tenant, ['orders.show']), 'tenant-api')
            ->getJson(self::TENANT_PAYMENTS.'?orderId=1')->assertForbidden();
        $this->actingAs($this->platformStaff(['payments.show']), 'admin-api')
            ->getJson(self::ADMIN_PAYMENTS.'?orderId=1')->assertForbidden();

        $this->actingAs($this->tenantStaff($this->tenant), 'tenant-api')
            ->getJson(self::TENANT_PAYMENTS.'?orderId[]=0')->assertUnprocessable()
            ->assertJsonValidationErrors('orderId');
        $this->actingAs($this->platformStaff(), 'admin-api')
            ->getJson(self::ADMIN_PAYMENTS.'?orderId=0')->assertUnprocessable()
            ->assertJsonValidationErrors('orderId');
    }

    public function test_payment_filters_validate_both_spellings_and_include_the_last_day(): void
    {
        $invoice = $this->makeInvoice($this->tenant, '100.00');
        $payment = $this->invoicePayment($invoice, '100.00');
        $payment->forceFill(['created_at' => '2026-11-14 23:59:59'])->save();
        $this->invoicePayment($invoice, '90.00');

        $this->actingAs($this->tenantStaff($this->tenant), 'tenant-api')
            ->getJson(self::TENANT_PAYMENTS.'?'.http_build_query([
                'invoice_id' => $invoice->id, 'status' => 'paid', 'provider' => 'paymob',
                'date_range' => ['2026-11-14', '2026-11-14'], 'amountRange' => ['100.00', '110.00'],
            ]))->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.id', $payment->id);
        $this->getJson(self::TENANT_PAYMENTS.'?order_id=1&orderId=2')
            ->assertUnprocessable()->assertJsonValidationErrors('orderId');
        $this->actingAs($this->platformStaff(), 'admin-api')
            ->getJson(self::ADMIN_PAYMENTS.'?search[]=x&amountRange[0][]=1&amountRange[1]=2&invoice_id[]=1')
            ->assertUnprocessable()->assertJsonValidationErrors(['search', 'amountRange.0', 'invoiceId']);

        $token = Auth::guard('user-api')->login(User::findOrFail($invoice->user_id));
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)->withToken($token)
            ->getJson(self::USER_PAYMENTS.'?dateRange[]=2026-11-15&dateRange[]=2026-11-14')
            ->assertUnprocessable()->assertJsonValidationErrors('dateRange.1');
    }

    public function test_direct_legacy_payment_retains_its_amount_without_an_invoice_total(): void
    {
        $order = $this->makeOrder($this->tenant, '29.95');
        $payment = Payment::factory()->paid()->create([
            'tenant_id' => $this->tenant->id,
            'order_id' => $order->id,
            'currency_id' => $this->currency->id,
            'amount' => '29.95',
        ]);
        $this->makeOrder($this->tenant, '50.00');

        $this->actingAs($this->tenantStaff($this->tenant), 'tenant-api')
            ->getJson(self::TENANT_PAYMENTS.'?orderId='.$order->id)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.id', $payment->id)
            ->assertJsonPath('data.data.0.amount', '29.95')
            ->assertJsonPath('data.data.0.order_payment', [
                'scope' => 'direct_order', 'invoice_amount' => null, 'invoice_total' => null, 'order_amount' => '29.95',
            ]);

        $this->getJson(self::TENANT_PAYMENTS.'?paymentId='.$payment->id)
            ->assertOk()->assertJsonMissingPath('data.data.0.order_payment');
    }

    public function test_one_invoice_payment_projects_the_exact_frozen_amount_for_each_seller(): void
    {
        $invoice = $this->makeInvoice($this->tenant, '125.00');
        $first = $this->makeOrder($this->tenant, '50.00', $invoice, Vendor::factory()->create());
        $second = $this->makeOrder($this->tenant, '75.00', $invoice, Vendor::factory()->create());
        $excluded = $this->makeOrder($this->tenant, '14.00', $invoice, Vendor::factory()->create());
        $payment = $this->invoicePayment($invoice, '100.00', '100.00', [[$first, '35.00'], [$second, '65.00']]);

        $this->actingAs($this->tenantStaff($this->tenant), 'tenant-api');
        foreach ([[$first, '35.00'], [$second, '65.00']] as [$order, $amount]) {
            $this->getJson(self::TENANT_PAYMENTS.'?orderId='.$order->id)
                ->assertOk()->assertJsonPath('data.pagination.total', 1)
                ->assertJsonPath('data.data.0.id', $payment->id)
                ->assertJsonPath('data.data.0.amount', '100.00')
                ->assertJsonPath('data.data.0.order_payment', [
                    'scope' => 'allocated_invoice', 'invoice_amount' => '100.00', 'invoice_total' => '125.00', 'order_amount' => $amount,
                ]);
        }
        $this->getJson(self::TENANT_PAYMENTS.'?orderId='.$excluded->id)
            ->assertOk()->assertJsonPath('data.pagination.total', 0);

        $this->actingAs($this->platformStaff(), 'admin-api')
            ->getJson(self::ADMIN_PAYMENTS.'?orderId='.$second->id.'&tenantId='.$this->tenant->id)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.id', $payment->id)
            ->assertJsonPath('data.data.0.order_payment.invoice_total', '125.00')
            ->assertJsonPath('data.data.0.order_payment.order_amount', '65.00');
    }

    public function test_historical_invoice_payment_is_shared_and_never_infers_an_order_amount(): void
    {
        $invoice = $this->makeInvoice($this->tenant, '104.20');
        $order = $this->makeOrder($this->tenant, '52.10', $invoice);
        $this->makeOrder($this->tenant, '52.10', $invoice);
        $unrelated = $this->makeOrder($this->tenant, '104.20');
        $legacy = $this->invoicePayment($invoice, '104.20');
        $legacyWithIntent = $this->invoicePayment($invoice, '30.00', '30.00');
        $legacyWithIntent->update(['metadata' => ['has_order_allocations' => false]]);
        $this->invoicePayment($invoice, '72.00', '72.00');

        $this->actingAs($this->tenantStaff($this->tenant), 'tenant-api')
            ->getJson(self::TENANT_PAYMENTS.'?orderId='.$order->id)
            ->assertOk()->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.data.0.id', $legacyWithIntent->id)
            ->assertJsonPath('data.data.0.order_payment', [
                'scope' => 'shared_invoice', 'invoice_amount' => '30.00', 'invoice_total' => '104.20', 'order_amount' => null,
            ])
            ->assertJsonPath('data.data.1.id', $legacy->id)
            ->assertJsonPath('data.data.1.order_payment', [
                'scope' => 'shared_invoice', 'invoice_amount' => '104.20', 'invoice_total' => '104.20', 'order_amount' => null,
            ]);
        $this->getJson(self::TENANT_PAYMENTS.'?orderId='.$unrelated->id)
            ->assertOk()->assertJsonPath('data.pagination.total', 0);
    }

    public function test_order_trace_has_stable_pagination_across_retry_rows(): void
    {
        $invoice = $this->makeInvoice($this->tenant, '100.00');
        $order = $this->makeOrder($this->tenant, '100.00', $invoice);
        $this->freezeTime();
        $first = $this->invoicePayment($invoice, '100.00', '100.00', [[$order, '100.00']]);
        $second = $this->invoicePayment($invoice, '100.00', '100.00', [[$order, '100.00']]);

        $url = self::TENANT_PAYMENTS.'?orderId='.$order->id.'&per_page=1';
        $this->actingAs($this->tenantStaff($this->tenant), 'tenant-api')
            ->getJson($url)->assertOk()->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.data.0.id', $second->id);
        $this->getJson($url.'&page=2')->assertOk()->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.data.0.id', $first->id);
    }

    public function test_buyer_payment_history_pages_stably_when_payments_share_a_timestamp(): void
    {
        $invoice = $this->makeInvoice($this->tenant, '100.00');
        $otherInvoice = $this->makeInvoice($this->tenant, '100.00');
        $this->freezeTime();
        $first = $this->invoicePayment($invoice, '100.00');
        $second = $this->invoicePayment($invoice, '100.00');
        $this->invoicePayment($otherInvoice, '100.00');

        $token = Auth::guard('user-api')->login(User::findOrFail($invoice->user_id));
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)->withToken($token);
        $this->getJson(self::USER_PAYMENTS.'?per_page=1')
            ->assertOk()->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.data.0.id', $second->id)
            ->assertJsonMissingPath('data.data.0.order_payment');
        $this->getJson(self::USER_PAYMENTS.'?per_page=1&page=2')
            ->assertOk()->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.data.0.id', $first->id);
    }

    public function test_order_trace_does_not_widen_tenant_scope_or_reveal_a_foreign_order(): void
    {
        $foreign = Tenant::factory()->create();
        $foreignInvoice = $this->makeInvoice($foreign, '84.00');
        $foreignOrder = $this->makeOrder($foreign, '84.00', $foreignInvoice);
        $localOrder = $this->makeOrder($this->tenant, '84.00');
        $this->invoicePayment($foreignInvoice, '84.00');
        // A legacy direct reference, even if written with the wrong tenant, cannot establish ownership.
        Payment::factory()->create([
            'tenant_id' => $foreign->id,
            'order_id' => $localOrder->id,
            'currency_id' => $this->currency->id,
        ]);

        $this->actingAs($this->tenantStaff($this->tenant), 'tenant-api')
            ->getJson(self::TENANT_PAYMENTS.'?orderId='.$foreignOrder->id.'&tenantId='.$foreign->id)
            ->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->actingAs($this->platformStaff(), 'admin-api')
            ->getJson(self::ADMIN_PAYMENTS.'?orderId='.$localOrder->id)
            ->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->getJson(self::ADMIN_PAYMENTS.'?orderId='.$foreignOrder->id.'&tenantId='.$this->tenant->id)
            ->assertOk()->assertJsonPath('data.pagination.total', 0);
    }

    private function tenantStaff(Tenant $tenant, array $permissions = ['payments.show']): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => $permissions,
        ]);

        return TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]);
    }

    private function platformStaff(array $permissions = ['payments.transactions.show']): Admin
    {
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => $permissions]);

        return Admin::factory()->create(['role_id' => $role->id]);
    }

    private function makeInvoice(Tenant $tenant, string $amount): Invoice
    {
        return Invoice::create([
            'tenant_id' => $tenant->id,
            'user_id' => User::factory()->create(['tenant_id' => $tenant->id])->id,
            'invoice_number' => 'INV-TEST-'.Str::random(12),
            'series' => 'standard',
            'idempotency_key' => Str::random(32),
            'currency_id' => $this->currency->id,
            'subtotal' => $amount,
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'shipping_total' => '0.00',
            'grand_total' => $amount,
            'tax_rate' => '0.00',
            'status' => InvoiceStatus::PAID,
            'issued_at' => now(),
        ]);
    }

    private function makeOrder(Tenant $tenant, string $amount, ?Invoice $invoice = null, ?Vendor $vendor = null): Order
    {
        return Order::factory()->paid()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $invoice?->user_id ?? User::factory()->create(['tenant_id' => $tenant->id])->id,
            'currency_id' => $this->currency->id,
            'invoice_id' => $invoice?->id,
            'vendor_id' => $vendor?->id,
            'grand_total' => $amount,
        ]);
    }

    /** @param list<array{Order, string}> $allocations */
    private function invoicePayment(Invoice $invoice, string $paymentAmount, ?string $intentAmount = null, array $allocations = []): Payment
    {
        $intent = $intentAmount === null ? null : PaymentIntent::create([
            'tenant_id' => $invoice->tenant_id,
            'invoice_id' => $invoice->id,
            'provider' => PaymentGatewayProvider::PAYMOB->value,
            'amount' => $intentAmount,
            'currency_id' => $this->currency->id,
            'status' => PaymentIntentStatus::SUCCEEDED,
        ]);

        foreach ($allocations as [$order, $amount]) {
            $intent->orderAllocations()->create([
                'tenant_id' => $invoice->tenant_id,
                'order_id' => $order->id,
                'currency_id' => $this->currency->id,
                'external_amount' => $amount,
                'wallet_amount' => '0.00',
                'gift_card_amount' => '0.00',
            ]);
        }

        return Payment::factory()->paymob()->paid()->create([
            'tenant_id' => $invoice->tenant_id,
            'order_id' => null,
            'invoice_id' => $invoice->id,
            'payment_intent_id' => $intent?->id,
            'currency_id' => $this->currency->id,
            'amount' => $paymentAmount,
            'metadata' => $intent === null ? null : ['has_order_allocations' => true],
        ]);
    }
}
