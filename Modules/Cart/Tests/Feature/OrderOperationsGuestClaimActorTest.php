<?php

declare(strict_types=1);

namespace Modules\Cart\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Auth\App\Contracts\User\OtpServiceInterface;
use Modules\Auth\App\Enums\OtpPurpose;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Cart\App\Support\GuestPurchaseProof;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderAddressTypeCode;
use Modules\Order\App\Enums\OrderOperationsActor;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class OrderOperationsGuestClaimActorTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_claim_to_global_customer_preserves_original_placement_and_customer_cancellation_actor(): void
    {
        config()->set('tenancy.enabled', true);
        Notification::fake();
        $store = Tenant::factory()->create();
        $origin = Tenant::factory()->create();
        $currency = Currency::factory()->create();
        $token = $this->postJson('/api/user/v1/guest/session', [], ['X-Tenant-ID' => $store->id])->assertCreated()->json('data.token');
        $session = GuestShoppingSession::query()->firstOrFail();
        $session->user->update(['guest_phone' => '01012345678']);
        app(TenantContextInterface::class)->initialize($store, Surface::CUSTOMER, Origin::UNIT_OF_WORK);
        $invoice = Invoice::create(['tenant_id' => $store->id, 'user_id' => $session->user_id, 'currency_id' => $currency->id,
            'invoice_number' => 'OPS-GUEST-ACTOR', 'subtotal' => '10.00', 'grand_total' => '10.00']);
        $order = Order::factory()->create(['tenant_id' => $store->id, 'user_id' => $session->user_id, 'invoice_id' => $invoice->id,
            'currency_id' => $currency->id, 'grand_total' => '10.00', 'is_guest_checkout' => 1, 'status' => OrderStatus::PENDING]);
        $order->addresses()->create(['tenant_id' => $store->id, 'type' => OrderAddressTypeCode::SHIPPING->value,
            'phone' => '01012345678', 'first_name' => 'Guest', 'last_name' => 'Buyer', 'address_line_1' => 'Test street']);
        $buyer = User::factory()->create(['tenant_id' => $origin->id, 'phone' => '201012345678']);
        $password = $buyer->password;
        $target = GuestPurchaseProof::otpTarget((int) $store->id, (int) $invoice->id, '201012345678');
        $issued = app(OtpServiceInterface::class)->issueOtp((int) $session->user_id, OtpPurpose::GuestPurchaseClaim->value, $target);
        $this->postJson('/api/user/v1/guest/claim', ['code' => $issued->code],
            ['X-Tenant-ID' => $store->id, 'X-Guest-Token' => $token])->assertOk();
        $this->assertSame((int) $buyer->id, (int) $order->fresh()->user_id);
        $this->assertSame((int) $origin->id, (int) $buyer->fresh()->tenant_id);
        $this->assertSame($password, $buyer->fresh()->password);
        $this->travel(2)->seconds();
        app(TenantContextInterface::class)->initialize($store, Surface::CUSTOMER, Origin::UNIT_OF_WORK);
        app(OrderServiceInterface::class)->updateStatus($order->fresh(), OrderStatus::CANCELLED, $buyer);
        $this->assertDatabaseHas('order_operations_placements', ['tenant_id' => $store->id, 'order_id' => $order->id,
            'user_id' => $session->user_id]);
        $this->assertDatabaseHas('order_operations_lifecycle', ['tenant_id' => $store->id, 'order_id' => $order->id,
            'actor_kind' => OrderOperationsActor::CUSTOMER->value]);
        $this->assertSame((int) $origin->id, (int) $buyer->fresh()->tenant_id);
    }
}
