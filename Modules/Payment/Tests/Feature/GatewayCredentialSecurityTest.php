<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Http\Resources\Admin\Payment\PaymentResource as AdminPaymentResource;
use Modules\Payment\App\Http\Resources\Api\Payment\PaymentResource as ApiPaymentResource;
use Modules\Payment\App\Http\Resources\Tenant\PaymentGateway\PaymentGatewayResource;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

class GatewayCredentialSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_hosted_paymob_uses_the_tenant_methods_and_returns_a_correlatable_order(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://accept.paymob.com/v1/intention/' => Http::response(['intention_order_id' => 81, 'client_secret' => 'fixture-token'], 201)]);
        $gateway = new PaymentGateway(['config' => [
            'secret_key' => 'test-secret', 'public_key' => 'test-public', 'integration_id' => '12',
            'valu_integration_id' => '34', 'sympl_integration_id' => '56',
        ]]);
        $result = (new PaymobGateway)->createIntent($gateway, [
            'amount' => '50.03', 'currency' => 'EGP', 'billing_data' => ['first_name' => 'Example'], 'order_reference' => 'DEMO-1',
        ]);
        Http::assertSent(fn ($request) => $request['amount'] === 5003 && $request['payment_methods'] === [12, 34, 56]
            && $request->hasHeader('Authorization', 'Token test-secret'));
        $this->assertSame('81', $result['provider_intent_id']);
        $this->assertNull($result['client_secret_reference']);
        $this->assertStringStartsWith('https://accept.paymob.com/unifiedcheckout/?', $result['redirect_url']);
    }

    public function test_express_checkout_restricts_the_hosted_intention_to_the_enrolled_wallet(): void
    {
        Http::preventStrayRequests();
        Http::fake(['*/v1/intention/' => Http::response(['intention_order_id' => 12, 'client_secret' => 'test'])]);
        $gateway = new PaymentGateway(['config' => [
            'secret_key' => 'test-secret', 'public_key' => 'test-public', 'integration_id' => '12',
            'sympl_integration_id' => '56', 'apple_pay_integration_id' => '76',
        ]]);
        (new PaymobGateway)->createIntent($gateway, [
            'amount' => '3.00', 'currency' => 'EGP', 'billing_data' => [], 'order_reference' => 'TEST-1', 'apple_pay' => true,
        ]);
        Http::assertSent(fn ($request) => $request['payment_methods'] === [76] && ! isset($request['card_tokens']));
    }

    public function test_saved_card_inquiry_returns_only_cards_matching_the_previous_provider_order(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/api/auth/tokens' => Http::response(['token' => 'auth-fixture']),
            '*/order_card_tokens' => Http::response([
                ['type' => 'TOKEN', 'obj' => ['order_id' => '80', 'token' => 'card-fixture']],
                ['type' => 'TOKEN', 'obj' => ['order_id' => '50', 'token' => 'other-fixture']],
            ]),
            '*/v1/intention/' => Http::response(['intention_order_id' => 81, 'client_secret' => 'fixture']),
        ]);
        $gateway = new PaymentGateway(['config' => ['api_key' => 'fixture', 'integration_id' => '12',
            'public_key' => 'fixture-public', 'secret_key' => 'fixture-secret']]);
        (new PaymobGateway)->createIntent($gateway, [
            'amount' => '2.00', 'currency' => 'EGP', 'billing_data' => [], 'order_reference' => 'TEST-2',
            'previous_provider_order' => '80',
        ]);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v1/intention/')
            && $request['card_tokens'] === ['card-fixture']);
    }

    public function test_gateway_config_never_appears_in_tenant_resource(): void
    {
        $tenant = Tenant::factory()->create();
        $gateway = PaymentGateway::factory()->paymob([
            'api_key' => 'super-secret-key',
        ])->create(['tenant_id' => $tenant->id]);

        $resource = (new PaymentGatewayResource($gateway))->resolve(request());

        $this->assertArrayNotHasKey('config', $resource);
        $this->assertStringNotContainsString('super-secret-key', json_encode($resource));
        $this->assertTrue($resource['has_config']);
    }

    public function test_payment_proof_path_never_in_user_resource(): void
    {
        $payment = Payment::factory()->create([
            'proof_path' => 'payment-proofs/secret-receipt.pdf',
        ]);

        $resource = (new ApiPaymentResource($payment))->resolve(request());

        $this->assertArrayNotHasKey('proof_path', $resource);
        $this->assertStringNotContainsString('secret-receipt.pdf', json_encode($resource));
        $this->assertTrue($resource['has_proof']);
    }

    public function test_payment_proof_path_never_in_admin_resource(): void
    {
        $payment = Payment::factory()->create([
            'proof_path' => 'payment-proofs/secret-receipt.pdf',
        ]);

        $resource = (new AdminPaymentResource($payment))->resolve(request());

        $this->assertArrayNotHasKey('proof_path', $resource);
        $this->assertStringNotContainsString('secret-receipt.pdf', json_encode($resource));
    }

    public function test_payment_without_proof_reports_has_proof_false(): void
    {
        $payment = Payment::factory()->create([
            'proof_path' => null,
        ]);

        $resource = (new ApiPaymentResource($payment))->resolve(request());

        $this->assertFalse($resource['has_proof']);
    }
}
