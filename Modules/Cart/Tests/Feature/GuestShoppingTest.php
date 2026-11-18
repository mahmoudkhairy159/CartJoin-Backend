<?php

declare(strict_types=1);

namespace Modules\Cart\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Auth\App\Contracts\User\OtpServiceInterface;
use Modules\Auth\App\Enums\OtpPurpose;
use Modules\Auth\App\Notifications\User\SendUserOtpNotification;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\OrderAddressTypeCode;
use Modules\Shipping\App\Enums\ShippingMethodType;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Shipping\App\Models\ShippingZone;
use Modules\Storefront\App\Models\StorefrontSettings;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

class GuestShoppingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('tenancy.enabled', true);
    }

    public function test_guest_token_is_hashed_and_bound_to_one_store(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $response = $this->postJson('/api/user/v1/guest/session', [], ['X-Tenant-ID' => $tenant->id])->assertCreated();
        $token = $response->json('data.token');
        $this->assertSame(64, strlen($token));
        $this->assertDatabaseHas('guest_shopping_sessions', ['tenant_id' => $tenant->id, 'token_hash' => hash('sha256', $token)]);
        $this->getJson('/api/user/v1/guest/cart', ['X-Tenant-ID' => $other->id, 'X-Guest-Token' => $token])->assertNotFound();
    }

    public function test_guest_can_view_basket_but_cannot_access_account_routes(): void
    {
        $tenant = Tenant::factory()->create();
        Currency::create(['code' => 'EGP', 'name' => 'Egyptian Pound', 'symbol' => 'EGP', 'exchange_rate' => '1.00', 'is_active' => 1]);
        $token = $this->postJson('/api/user/v1/guest/session', [], ['X-Tenant-ID' => $tenant->id])->json('data.token');
        $headers = ['X-Tenant-ID' => $tenant->id, 'X-Guest-Token' => $token];
        $this->getJson('/api/user/v1/guest/cart', $headers)->assertOk()->assertJsonPath('data.items', []);
        $this->getJson('/api/user/v1/invoices', $headers)->assertUnauthorized();
        $this->getJson('/api/user/v1/guest/invoices/999', $headers)->assertNotFound();
    }

    public function test_expired_guest_capability_is_rejected(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->postJson('/api/user/v1/guest/session', [], ['X-Tenant-ID' => $tenant->id])->json('data.token');
        GuestShoppingSession::query()->update(['expires_at' => now()->subMinute()]);
        $this->getJson('/api/user/v1/guest/cart', ['X-Tenant-ID' => $tenant->id, 'X-Guest-Token' => $token])->assertNotFound();
    }

    public function test_checkout_requires_phone_and_accepts_omitted_email(): void
    {
        $tenant = Tenant::factory()->create();
        $token = $this->postJson('/api/user/v1/guest/session', [], ['X-Tenant-ID' => $tenant->id])->json('data.token');
        $headers = ['X-Tenant-ID' => $tenant->id, 'X-Guest-Token' => $token];
        $payload = ['shipping_address' => ['first_name' => 'Guest', 'last_name' => 'Buyer', 'address_line_1' => '10 Test Street', 'city' => 'Cairo', 'country' => 'EG']];
        $this->postJson('/api/user/v1/guest/checkout', $payload, $headers)->assertUnprocessable()->assertJsonValidationErrors('shipping_address.phone');
        $payload['shipping_address']['phone'] = '01012345678';
        $this->postJson('/api/user/v1/guest/checkout', $payload, $headers)->assertUnprocessable()->assertJsonMissingValidationErrors(['email', 'shipping_address.phone']);
    }

    public function test_phone_verification_creates_a_phone_only_account_and_revokes_guest_access(): void
    {
        [$tenant, $session, $headers] = $this->purchaseFixture();
        $issued = app(OtpServiceInterface::class)->issueOtp((int) $session->user_id, OtpPurpose::GuestPurchaseClaim->value, '201012345678');
        $this->postJson('/api/user/v1/guest/claim', ['code' => $issued->code, 'password' => 'PhoneGuest@123', 'password_confirmation' => 'PhoneGuest@123'], $headers)->assertOk();
        $this->assertDatabaseHas('users', ['id' => $session->user_id, 'is_guest' => 0, 'phone' => '201012345678', 'email' => null]);
        $this->getJson('/api/user/v1/guest/cart', $headers)->assertNotFound();
        $this->postJson('/api/user/v1/auth/login', ['identity' => '01012345678', 'password' => 'PhoneGuest@123'], ['X-Tenant-ID' => $tenant->id])->assertOk();
    }

    public function test_guest_claim_requires_proof_and_only_transfers_its_own_purchases(): void
    {
        [$tenant, $session, $headers] = $this->purchaseFixture();
        $buyer = User::factory()->create(['tenant_id' => $tenant->id, 'phone' => '201012345678', 'email' => null]);
        $otp = app(OtpServiceInterface::class);
        $issued = $otp->issueOtp((int) $session->user_id, OtpPurpose::GuestPurchaseClaim->value, '201012345678');
        $this->postJson('/api/user/v1/guest/claim', ['code' => '000000'], $headers)->assertUnprocessable();
        $this->assertDatabaseHas('invoices', ['invoice_number' => 'GUEST-TEST', 'user_id' => $session->user_id]);
        $this->postJson('/api/user/v1/guest/claim', ['code' => $issued->code], $headers)->assertOk();
        $this->assertDatabaseHas('invoices', ['invoice_number' => 'GUEST-TEST', 'user_id' => $buyer->id]);
    }

    public function test_verified_guest_claim_reuses_global_account_without_changing_credentials_or_signup_origin(): void
    {
        [$store, $session, $headers] = $this->purchaseFixture();
        $origin = Tenant::factory()->create();
        $buyer = User::factory()->create(['tenant_id' => $origin->id, 'phone' => '201012345678', 'password' => 'OriginalCustomer@123']);
        $password = $buyer->password;
        $issued = app(OtpServiceInterface::class)->issueOtp((int) $session->user_id, OtpPurpose::GuestPurchaseClaim->value, '201012345678');
        $this->postJson('/api/user/v1/guest/claim', ['code' => $issued->code], $headers)->assertOk();
        $this->assertDatabaseHas('invoices', ['invoice_number' => 'GUEST-TEST', 'tenant_id' => $store->id, 'user_id' => $buyer->id]);
        $this->assertDatabaseHas('tenant_customers', ['tenant_id' => $store->id, 'user_id' => $buyer->id]);
        $this->assertSame($origin->id, $buyer->fresh()->tenant_id);
        $this->assertSame($password, $buyer->fresh()->password);
        $this->assertSame(1, User::query()->where('is_guest', 0)->count());
    }

    public function test_tracking_requires_purchase_phone_and_single_use_proof_and_hides_personal_data(): void
    {
        [$tenant, $session] = $this->purchaseFixture();
        $headers = ['X-Tenant-ID' => $tenant->id];
        $orderId = DB::table('orders')->insertGetId([
            'tenant_id' => $tenant->id, 'user_id' => $session->user_id, 'currency_id' => Currency::firstOrFail()->id,
            'order_number' => 'TRACK-DEMO', 'is_guest_checkout' => 1, 'payable_total' => '10.00',
        ]);
        DB::table('order_addresses')->insert([
            'order_id' => $orderId, 'tenant_id' => $tenant->id, 'type' => OrderAddressTypeCode::SHIPPING->value, 'phone' => '01012345678',
            'first_name' => 'Private', 'last_name' => 'Contact', 'address_line_1' => 'Private street',
        ]);
        $form = ['order_number' => 'TRACK-DEMO', 'phone' => '01012345678'];
        $this->postJson('/api/user/v1/guest/tracking/request', ['order_number' => 'UNKNOWN', 'phone' => '01012345678'], $headers)->assertStatus(202);
        Notification::fake();
        config(['user_auth.user.sms_otp_enabled' => true]);
        $this->postJson('/api/user/v1/guest/tracking/request', $form, $headers)->assertStatus(202);
        $alerts = Notification::sent($session->user, SendUserOtpNotification::class);
        $this->assertCount(1, $alerts);
        $message = $alerts->first()->toSmsMisr($session->user);
        $this->assertSame('201012345678', $message->mobile);
        $form['code'] = $message->otp;
        $this->travel(61)->seconds();
        $path = '/api/user/v1/guest/tracking';
        $this->postJson($path, $form, ['X-Tenant-ID' => Tenant::factory()->create()->id])->assertNotFound();
        $this->postJson($path, [...$form, 'phone' => '01000000000'], $headers)->assertNotFound();
        $response = $this->postJson($path, $form, $headers)->assertOk()->assertJsonPath('data.order_number', 'TRACK-DEMO');
        $this->assertSame(['order_number', 'status', 'shipments'], array_keys($response->json('data')));
        $this->travel(61)->seconds();
        $this->postJson($path, $form, $headers)->assertNotFound();
    }

    private function purchaseFixture(): array
    {
        $tenant = Tenant::factory()->create();
        $currency = Currency::create(['code' => 'EGP', 'name' => 'Egyptian Pound', 'symbol' => 'EGP', 'exchange_rate' => '1.00', 'is_active' => 1]);
        $token = $this->postJson('/api/user/v1/guest/session', [], ['X-Tenant-ID' => $tenant->id])->json('data.token');
        $session = GuestShoppingSession::query()->firstOrFail();
        $session->user->update(['guest_phone' => '01012345678']);
        Invoice::create(['tenant_id' => $tenant->id, 'user_id' => $session->user_id, 'currency_id' => $currency->id, 'invoice_number' => 'GUEST-TEST', 'subtotal' => '10.00', 'grand_total' => '10.00']);

        return [$tenant, $session, ['X-Tenant-ID' => $tenant->id, 'X-Guest-Token' => $token]];
    }

    public function test_disabling_guest_checkout_keeps_existing_receipts_accessible(): void
    {
        [$tenant, $session, $headers] = $this->purchaseFixture();
        StorefrontSettings::create(['tenant_id' => $tenant->id, 'guest_checkout_enabled' => 0]);
        $zone = ShippingZone::create(['tenant_id' => $tenant->id, 'is_active' => 1, 'en' => ['name' => 'Guest checkout zone']]);
        $method = ShippingMethod::create(['tenant_id' => $tenant->id, 'shipping_zone_id' => $zone->id,
            'type' => ShippingMethodType::FREE, 'is_active' => 1, 'en' => ['name' => 'Guest checkout method']]);
        $payload = ['payment_method' => 'cod', 'shipping_method_id' => $method->id, 'shipping_address' => ['first_name' => 'Demo', 'last_name' => 'Guest', 'phone' => '01012345678', 'address_line_1' => '10 Demo Street', 'city' => 'Cairo', 'country' => 'EG']];
        $this->postJson('/api/user/v1/guest/checkout', $payload, $headers)->assertUnprocessable()->assertJsonValidationErrors('guest_checkout');
        $this->getJson('/api/user/v1/guest/invoices/1', $headers)->assertOk();
    }

    public function test_another_guest_in_the_same_store_cannot_read_the_purchase(): void
    {
        [$tenant, $session, $headers] = $this->purchaseFixture();
        $otherToken = $this->postJson('/api/user/v1/guest/session', [], ['X-Tenant-ID' => $tenant->id])->assertCreated()->json('data.token');
        $this->getJson('/api/user/v1/guest/invoices/1', ['X-Tenant-ID' => $tenant->id, 'X-Guest-Token' => $otherToken])->assertNotFound();
    }
}
