<?php

declare(strict_types=1);

namespace Modules\Cart\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Auth\App\Contracts\User\OtpServiceInterface;
use Modules\Auth\App\DTOs\IssuedUserOtp;
use Modules\Auth\App\Enums\OtpPurpose;
use Modules\Auth\App\Notifications\User\SendUserOtpNotification;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Cart\App\Support\GuestPurchaseProof;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\Tests\Feature\Concerns\BuildsCheckoutReference;
use Modules\Order\App\Enums\OrderAddressTypeCode;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Shipping\App\Enums\ShippingMethodType;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Shipping\App\Models\ShippingZone;
use Modules\Storefront\App\Contracts\ShoppingMeasurementServiceInterface;
use Modules\Storefront\App\Enums\ShoppingMeasurementActor;
use Modules\Storefront\App\Models\StorefrontSettings;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

class GuestShoppingTest extends TestCase
{
    use BuildsCheckoutReference;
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

    public function test_failed_guest_claim_cannot_rebind_an_optional_shopping_journey(): void
    {
        [$tenant, $session, $headers] = $this->purchaseFixture();
        User::factory()->create(['tenant_id' => $tenant->id, 'phone' => '201012345678']);
        [$headers, $journeyToken] = $this->measuredGuest($tenant, $headers);
        $issued = $this->issueClaimProof($session);
        $wrong = $issued->code === '000001' ? '000002' : '000001';

        $this->postJson('/api/user/v1/guest/claim', ['code' => $wrong], $headers)->assertUnprocessable();

        $this->assertDatabaseHas('shopping_journeys', ['token_hash' => hash('sha256', $journeyToken), 'actor_kind' => ShoppingMeasurementActor::GUEST->value]);
        $this->assertDatabaseHas('invoices', ['invoice_number' => 'GUEST-TEST', 'user_id' => $session->user_id]);
        $this->assertSame(0, DB::table('shopping_funnel_events')->count());
    }

    public function test_verified_guest_claim_preserves_the_capability_without_inventing_earlier_stages(): void
    {
        [$tenant, $session, $headers] = $this->purchaseFixture();
        $origin = Tenant::factory()->create();
        $buyer = User::factory()->create(['tenant_id' => $origin->id, 'phone' => '201012345678']);
        [$headers, $journeyToken] = $this->measuredGuest($tenant, $headers);
        $issued = $this->issueClaimProof($session);

        $this->postJson('/api/user/v1/guest/claim', ['code' => $issued->code], $headers)->assertOk();

        $this->assertDatabaseHas('shopping_journeys', ['token_hash' => hash('sha256', $journeyToken), 'actor_kind' => ShoppingMeasurementActor::AUTHENTICATED->value]);
        $this->assertDatabaseHas('invoices', ['invoice_number' => 'GUEST-TEST', 'user_id' => $buyer->id]);
        $this->assertSame($origin->id, $buyer->fresh()->tenant_id);
        $this->assertSame(0, DB::table('shopping_funnel_events')->count());
        $this->actingAs($buyer, 'user-api');
        $this->getJson('/api/user/v1/storefront/measurement/journeys/current', $headers)
            ->assertOk()->assertJsonPath('data.choice', 'allowed')->assertJsonPath('data.status', 'active');
    }

    public function test_verified_cart_merge_preserves_the_journey_without_counting_copied_lines_as_new_additions(): void
    {
        [$tenant, $session, $headers] = $this->purchaseFixture();
        [$headers, $journeyToken] = $this->measuredGuest($tenant, $headers);
        app(TenantContextInterface::class)->initialize($tenant, Surface::CUSTOMER, Origin::UNIT_OF_WORK);
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => null]);
        $variant = ProductVariant::factory()->create(['tenant_id' => $tenant->id, 'product_id' => $product->id, 'is_active' => 1, 'price' => '10.00']);
        $cart = Cart::create(['tenant_id' => $tenant->id, 'user_id' => $session->user_id,
            'currency_id' => Currency::firstOrFail()->id, 'expires_at' => now()->addDay(), 'subtotal' => '10.00',
            'discount_total' => '0.00', 'tax_total' => '0.00', 'grand_total' => '10.00']);
        CartItem::create(['tenant_id' => $tenant->id, 'cart_id' => $cart->id,
            'variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '10.00', 'line_total' => '10.00']);
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        app(TenantContextInterface::class)->end();
        $this->actingAs($buyer, 'user-api');

        $this->postJson('/api/user/v1/cart/merge-guest', [], $headers)->assertOk();
        $this->postJson('/api/user/v1/cart/merge-guest', [], $headers)->assertOk();

        $this->assertDatabaseHas('shopping_journeys', ['token_hash' => hash('sha256', $journeyToken),
            'actor_kind' => ShoppingMeasurementActor::AUTHENTICATED->value, 'context_invalidated_at' => null]);
        $this->assertSame(0, $cart->items()->count());
        $this->assertSame(0, DB::table('shopping_funnel_events')->count());
        $buyerCart = Cart::query()->where('tenant_id', $tenant->id)->where('user_id', $buyer->id)->firstOrFail();
        $this->assertSame(1, (int) $buyerCart->items()->where('variant_id', $variant->id)->value('quantity'));
    }

    private function measuredGuest(Tenant $tenant, array $headers): array
    {
        app(TenantContextInterface::class)->initialize($tenant, Surface::CUSTOMER, Origin::UNIT_OF_WORK);
        $policy = app(ShoppingMeasurementServiceInterface::class)->updatePolicy((int) $tenant->id, true, 1);
        app(TenantContextInterface::class)->end();
        $token = $this->postJson('/api/user/v1/storefront/measurement/journeys', ['notice_version' => $policy['notice_version']], $headers)
            ->assertCreated()->json('data.token');

        return [$headers + ['X-Shopping-Journey' => $token], $token];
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

    public function test_refused_account_promotion_keeps_the_receipt_and_proof_for_retry(): void
    {
        [$tenant, $session, $headers] = $this->purchaseFixture();
        $issued = $this->issueClaimProof($session);
        $payload = ['code' => $issued->code, 'password' => 'PhoneGuest@123', 'password_confirmation' => 'PhoneGuest@123'];
        $attempts = 0;
        User::updating(static function (User $user) use (&$attempts): bool {
            return ! $user->isDirty('is_guest') || ++$attempts > 1;
        });

        $this->postJson('/api/user/v1/guest/claim', $payload, $headers)->assertStatus(500);
        $this->assertSame(1, $attempts);
        $this->assertDatabaseHas('users', ['id' => $session->user_id, 'is_guest' => 1]);
        $this->assertDatabaseMissing('tenant_customers', ['tenant_id' => $tenant->id, 'user_id' => $session->user_id]);
        $this->getJson('/api/user/v1/guest/cart', $headers)->assertOk();

        $this->postJson('/api/user/v1/guest/claim', $payload, $headers)->assertOk()->assertJsonPath('data.claimed', true);
        $this->assertDatabaseHas('users', ['id' => $session->user_id, 'is_guest' => 0]);
        $this->assertDatabaseHas('tenant_customers', ['tenant_id' => $tenant->id, 'user_id' => $session->user_id]);
        $this->getJson('/api/user/v1/guest/cart', $headers)->assertNotFound();
    }

    public function test_phone_verification_creates_a_phone_only_account_and_revokes_guest_access(): void
    {
        [$tenant, $session, $headers] = $this->purchaseFixture();
        $issued = $this->issueClaimProof($session);
        $this->postJson('/api/user/v1/guest/claim', ['code' => $issued->code, 'password' => 'PhoneGuest@123', 'password_confirmation' => 'PhoneGuest@123'], $headers)->assertOk();
        $this->assertDatabaseHas('users', ['id' => $session->user_id, 'is_guest' => 0, 'phone' => '201012345678', 'email' => null]);
        $this->getJson('/api/user/v1/guest/cart', $headers)->assertNotFound();
        $this->postJson('/api/user/v1/auth/login', ['identity' => '01012345678', 'password' => 'PhoneGuest@123'], ['X-Tenant-ID' => $tenant->id])->assertOk();
    }

    public function test_guest_claim_requires_proof_and_only_transfers_its_own_purchases(): void
    {
        [$tenant, $session, $headers] = $this->purchaseFixture();
        $buyer = User::factory()->create(['tenant_id' => $tenant->id, 'phone' => '201012345678', 'email' => null]);
        $issued = $this->issueClaimProof($session);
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
        $invoice = Invoice::query()->where('invoice_number', 'GUEST-TEST')->sole();
        $invoiceSnapshot = $invoice->getRawOriginal();
        $orderId = DB::table('orders')->where('invoice_id', $invoice->id)->value('id');
        $shipping = DB::table('order_addresses')->where('order_id', $orderId)->first();
        $line = ['invoice_id' => $invoice->id, 'sku' => 'GUEST-ITEM', 'quantity' => 1,
            'unit_price' => '10.00', 'line_subtotal' => '10.00', 'line_total' => '10.00'];
        DB::table('invoice_items')->insert($line);
        $issued = $this->issueClaimProof($session);

        $this->postJson('/api/user/v1/guest/claim', ['code' => $issued->code], $headers)->assertOk();

        $this->assertSame(array_replace($invoiceSnapshot, ['user_id' => $buyer->id]), $invoice->refresh()->getRawOriginal());
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'tenant_id' => $store->id, 'user_id' => $buyer->id]);
        $this->assertDatabaseHas('invoice_items', $line);
        $this->assertEquals($shipping, DB::table('order_addresses')->where('order_id', $orderId)->first());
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
        $other = DB::table('orders')->insertGetId([
            'tenant_id' => $tenant->id, 'user_id' => $session->user_id, 'currency_id' => Currency::firstOrFail()->id,
            'order_number' => 'TRACK-OTHER', 'is_guest_checkout' => 1, 'payable_total' => '10.00',
        ]);
        DB::table('order_addresses')->insert([
            'order_id' => $other, 'tenant_id' => $tenant->id, 'type' => OrderAddressTypeCode::SHIPPING->value, 'phone' => '01012345678',
            'first_name' => 'Private', 'last_name' => 'Contact', 'address_line_1' => 'Private street',
        ]);
        $this->postJson($path, [...$form, 'order_number' => 'TRACK-OTHER'], $headers)->assertNotFound();
        $response = $this->postJson($path, $form, $headers)->assertOk()->assertJsonPath('data.order_number', 'TRACK-DEMO');
        $this->assertSame(['order_number', 'status', 'shipments'], array_keys($response->json('data')));
        $this->travel(61)->seconds();
        $this->postJson($path, $form, $headers)->assertNotFound();
    }

    public function test_replaced_delivery_phone_cannot_receive_the_original_purchase_proof(): void
    {
        [$tenant] = $this->purchaseFixture();
        $invoice = Invoice::sole();
        DB::table('invoices')->where('id', $invoice->id)->update([
            'guest_claim_phone_hash' => GuestPurchaseProof::fingerprint($tenant->id, $invoice->id, '201012345678'),
        ]);
        DB::table('order_addresses')->where('tenant_id', $tenant->id)->update(['phone' => '01000000000']);
        Notification::fake();
        config(['user_auth.user.sms_otp_enabled' => true]);
        $this->postJson('/api/user/v1/guest/tracking/request', [
            'order_number' => 'GUEST-TEST', 'phone' => '01000000000',
        ], ['X-Tenant-ID' => $tenant->id])->assertStatus(202);
        Notification::assertNothingSent();
    }

    public function test_expired_or_invalid_tracking_proof_never_grants_purchase_access(): void
    {
        [$tenant, $session] = $this->purchaseFixture();
        $headers = ['X-Tenant-ID' => $tenant->id];
        $form = ['order_number' => 'GUEST-TEST', 'phone' => '01012345678'];
        $path = '/api/user/v1/guest/tracking';
        Notification::fake();
        config(['user_auth.user.sms_otp_enabled' => true]);
        $this->postJson($path.'/request', $form, $headers)->assertStatus(202);
        $message = Notification::sent($session->user, SendUserOtpNotification::class)->sole()->toSmsMisr($session->user);
        $this->postJson($path, $form + ['code' => '000000'], $headers)->assertNotFound();
        $this->travel(1)->day();
        $this->postJson($path, $form + ['code' => $message->otp], $headers)->assertNotFound();
        $this->getJson('/api/user/v1/guest/checkout/recover', $headers)->assertNotFound();
    }

    private function purchaseFixture(): array
    {
        $tenant = Tenant::factory()->create();
        $currency = Currency::create(['code' => 'EGP', 'name' => 'Egyptian Pound', 'symbol' => 'EGP', 'exchange_rate' => '1.00', 'is_active' => 1]);
        $token = $this->postJson('/api/user/v1/guest/session', [], ['X-Tenant-ID' => $tenant->id])->json('data.token');
        $session = GuestShoppingSession::query()->firstOrFail();
        $session->user->update(['guest_phone' => '01012345678']);
        $this->addPurchase($session, $currency, 'GUEST-TEST', '01012345678');

        return [$tenant, $session, ['X-Tenant-ID' => $tenant->id, 'X-Guest-Token' => $token]];
    }

    private function addPurchase(GuestShoppingSession $session, Currency $currency, string $number, string $phone): Invoice
    {
        $invoice = Invoice::create(['tenant_id' => $session->tenant_id, 'user_id' => $session->user_id,
            'currency_id' => $currency->id, 'invoice_number' => $number, 'subtotal' => '10.00', 'grand_total' => '10.00']);
        $orderId = DB::table('orders')->insertGetId([
            'tenant_id' => $session->tenant_id, 'user_id' => $session->user_id, 'currency_id' => $currency->id,
            'invoice_id' => $invoice->id, 'order_number' => $number, 'is_guest_checkout' => 1, 'payable_total' => '10.00',
        ]);
        DB::table('order_addresses')->insert([
            'order_id' => $orderId, 'tenant_id' => $session->tenant_id, 'type' => OrderAddressTypeCode::SHIPPING->value,
            'phone' => $phone, 'first_name' => 'Guest', 'last_name' => 'Buyer', 'address_line_1' => 'Test street',
        ]);

        return $invoice;
    }

    private function issueClaimProof(GuestShoppingSession $session): IssuedUserOtp
    {
        $invoice = Invoice::query()->where('tenant_id', $session->tenant_id)->where('user_id', $session->user_id)->sole();
        $target = GuestPurchaseProof::otpTarget((int) $session->tenant_id, (int) $invoice->id, '201012345678');

        return app(OtpServiceInterface::class)->issueOtp((int) $session->user_id, OtpPurpose::GuestPurchaseClaim->value, $target);
    }

    public function test_guest_claim_only_attaches_the_proved_invoice_when_a_session_has_multiple_contacts(): void
    {
        [$tenant, $session, $headers] = $this->purchaseFixture();
        $first = Invoice::query()->where('invoice_number', 'GUEST-TEST')->firstOrFail();
        $cart = Cart::create(['tenant_id' => $tenant->id, 'user_id' => $session->user_id, 'currency_id' => $first->currency_id]);
        $checkout = $this->referenceFor($cart)['checkout_id'];
        DB::table('checkout_sessions')->where('public_id', $checkout)->update(['confirmed_at' => now()]);
        DB::table('invoices')->where('id', $first->id)->update(['checkout_session_id' => $checkout]);
        $second = $this->addPurchase($session, Currency::firstOrFail(), 'GUEST-SECOND', '01000000000');
        $session->user->update(['guest_phone' => '01000000000']);
        Notification::fake();
        $this->postJson('/api/user/v1/guest/claim/request', ['invoice_id' => $first->id], $headers)->assertOk();
        $proof = Notification::sent($session->user, SendUserOtpNotification::class)->sole()->toSmsMisr($session->user);
        $this->assertSame('201012345678', $proof->mobile);
        $payload = ['code' => $proof->otp, 'password' => 'PhoneGuest@123', 'password_confirmation' => 'PhoneGuest@123'];
        $this->postJson('/api/user/v1/guest/claim', $payload + ['invoice_id' => $second->id], $headers)->assertUnprocessable();
        $this->postJson('/api/user/v1/guest/claim', $payload + ['invoice_id' => $first->id], $headers)
            ->assertOk()->assertJsonPath('data.guest_access_retained', true);

        $buyer = User::query()->where('normalized_phone', '201012345678')->sole();
        $this->assertNotSame($session->user_id, $buyer->id);
        $this->assertDatabaseHas('invoices', ['id' => $first->id, 'tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        $this->assertDatabaseHas('invoices', ['id' => $second->id, 'tenant_id' => $tenant->id, 'user_id' => $session->user_id]);
        $this->getJson("/api/user/v1/guest/invoices/{$second->id}", $headers)->assertOk();
        $this->getJson("/api/user/v1/guest/checkout/{$checkout}", $headers)->assertNotFound();
        $this->getJson('/api/user/v1/guest/checkout/recover', $headers)->assertOk()->assertJsonCount(0, 'data.checkouts');
        auth()->forgetGuards();
        $login = $this->postJson('/api/user/v1/auth/login', ['identity' => '01012345678', 'password' => 'PhoneGuest@123'], ['X-Tenant-ID' => $tenant->id])->assertOk();
        $this->getJson('/api/user/v1/checkout/recover', ['X-Tenant-ID' => $tenant->id, 'Authorization' => 'Bearer '.$login->json('data.token')])
            ->assertOk()->assertJsonCount(1, 'data.checkouts')->assertJsonPath('data.checkouts.0.invoice_id', $first->id);
    }

    public function test_disabling_guest_checkout_keeps_existing_receipts_accessible(): void
    {
        [$tenant, $session, $headers] = $this->purchaseFixture();
        StorefrontSettings::updateOrCreate(['tenant_id' => $tenant->id], ['guest_checkout_enabled' => 0]);
        $zone = ShippingZone::create(['tenant_id' => $tenant->id, 'is_active' => 1, 'en' => ['name' => 'Guest checkout zone']]);
        $method = ShippingMethod::create(['tenant_id' => $tenant->id, 'shipping_zone_id' => $zone->id,
            'type' => ShippingMethodType::FREE, 'is_active' => 1, 'en' => ['name' => 'Guest checkout method']]);
        $payload = ['payment_method' => 'cod', 'shipping_method_id' => $method->id, 'shipping_address' => ['first_name' => 'Demo', 'last_name' => 'Guest', 'phone' => '01012345678', 'address_line_1' => '10 Demo Street', 'city' => 'Cairo', 'country' => 'EG']];
        $cart = Cart::create(['tenant_id' => $tenant->id, 'user_id' => $session->user_id, 'currency_id' => Currency::firstOrFail()->id]);
        $payload += $this->referenceFor($cart) + ['quote_revision' => str_repeat('a', 64), 'tender_revision' => str_repeat('b', 64),
            'quoted_external_payment_due' => '10.00', 'wallet_hold_public_id' => null];
        $this->postJson('/api/user/v1/guest/checkout', $payload, $headers + ['Idempotency-Key' => 'guest-checkout-disabled'])
            ->assertUnprocessable()->assertJsonValidationErrors('guest_checkout');
        $this->getJson('/api/user/v1/guest/invoices/1', $headers)->assertOk();
    }

    public function test_another_guest_in_the_same_store_cannot_read_the_purchase(): void
    {
        [$tenant, $session, $headers] = $this->purchaseFixture();
        $otherToken = $this->postJson('/api/user/v1/guest/session', [], ['X-Tenant-ID' => $tenant->id])->assertCreated()->json('data.token');
        $this->getJson('/api/user/v1/guest/invoices/1', ['X-Tenant-ID' => $tenant->id, 'X-Guest-Token' => $otherToken])->assertNotFound();
    }
}
