<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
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
