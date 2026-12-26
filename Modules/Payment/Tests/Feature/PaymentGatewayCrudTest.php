<?php

declare(strict_types=1);

namespace Modules\Payment\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Currency\App\Models\Currency;
use Modules\Payment\App\Contracts\PaymentGatewayServiceInterface;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentGatewayProviderCode;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

class PaymentGatewayCrudTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->tenantId = (int) $this->tenant->id;
    }

    public function test_platform_allowlist_filters_available_tenant_methods(): void
    {
        foreach ([PaymentGatewayProvider::COD, PaymentGatewayProvider::PAYMOB] as $provider) {
            PaymentGateway::factory()->create([
                'tenant_id' => $this->tenantId,
                'provider' => $provider,
                'is_active' => 1,
            ]);
        }

        $payments = app(PaymentServiceInterface::class);
        $settings = app(PlatformSettingServiceInterface::class);
        $this->assertCount(2, $payments->getActiveMethods($this->tenantId));

        $settings->update(['payment_providers_enabled' => ' PAYMOB ']);
        $this->assertSame(
            [PaymentGatewayProvider::PAYMOB],
            $payments->getActiveMethods($this->tenantId)->pluck('provider')->all(),
        );

        $settings->update(['payment_providers_enabled' => null]);
        $this->assertCount(2, $payments->getActiveMethods($this->tenantId));
    }

    public function test_gateway_config_is_encrypted_on_write(): void
    {
        $gateway = PaymentGateway::factory()->paymob([
            'api_key' => 'secret-key-123',
            'hmac_secret' => 'secret-hmac-456',
        ])->create([
            'tenant_id' => $this->tenantId,
        ]);

        // The raw DB value must NOT contain the plaintext secret.
        $rawConfig = $gateway->getRawOriginal('config');
        $this->assertStringNotContainsString('secret-key-123', $rawConfig);
        $this->assertStringNotContainsString('secret-hmac-456', $rawConfig);

        // But decryptConfig() returns the original plaintext.
        $decrypted = $gateway->decryptConfig();
        $this->assertEquals('secret-key-123', $decrypted['api_key']);
        $this->assertEquals('secret-hmac-456', $decrypted['hmac_secret']);
    }

    public function test_unreadable_paymob_binding_leaves_other_methods_available(): void
    {
        config(['payment.test_adapter_enabled' => false]);
        PaymentGateway::factory()->cod()->create(['tenant_id' => $this->tenantId, 'is_active' => 1]);
        $paymob = PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId, 'is_active' => 1]);
        DB::table('payment_gateways')->where('id', $paymob->id)->update(['config' => 'unreadable-test-ciphertext']);

        $payments = app(PaymentServiceInterface::class);
        $this->assertSame([PaymentGatewayProvider::COD], $payments->getActiveMethods($this->tenantId)->pluck('provider')->all());
        $this->assertSame([PaymentGatewayProvider::COD], $payments->getActiveMethods($this->tenantId, guest: true)->pluck('provider')->all());
    }

    public function test_open_paymob_attempt_prevents_replacement_until_it_finishes(): void
    {
        $paymob = PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId, 'is_active' => 1]);
        $intent = PaymentIntent::create([
            'tenant_id' => $this->tenantId,
            'provider' => PaymentGatewayProvider::PAYMOB->value,
            'amount' => '12.00',
            'currency_id' => Currency::factory()->create()->id,
            'status' => PaymentIntentStatus::REQUIRES_ACTION,
        ]);

        $gatewayService = app(PaymentGatewayServiceInterface::class);
        $replacement = ['api_key' => 'new-test-key', 'integration_id' => '12', 'hmac_secret' => 'new-test-signature-key'];
        $gatewayService->updateForTenant(['is_active' => 0], $paymob->id, $this->tenantId);
        $original = $paymob->getRawOriginal('config');
        try {
            $gatewayService->updateForTenant(['config' => $replacement], $paymob->id, $this->tenantId);
            $this->fail('Expected the outstanding attempt to prevent credential replacement.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('config', $e->errors());
        }
        $this->assertSame($original, $paymob->fresh()->getRawOriginal('config'));

        $intent->update(['status' => PaymentIntentStatus::FAILED]);
        $updated = $gatewayService->updateForTenant(['config' => $replacement], $paymob->id, $this->tenantId);
        $this->assertSame($replacement, $updated->decryptConfig());
    }

    public function test_gateway_config_is_hidden_from_array_serialization(): void
    {
        $gateway = PaymentGateway::factory()->paymob([
            'api_key' => 'leaked-if-visible',
        ])->create([
            'tenant_id' => $this->tenantId,
        ]);

        $array = $gateway->toArray();

        $this->assertArrayNotHasKey('config', $array);
        $this->assertStringNotContainsString('leaked-if-visible', json_encode($array));
    }

    public function test_gateway_has_config_accessor_returns_bool(): void
    {
        $withConfig = PaymentGateway::factory()->paymob()->create([
            'tenant_id' => $this->tenantId,
        ]);
        $withoutConfig = PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
            'config' => null,
        ]);

        $this->assertTrue((bool) $withConfig->has_config);
        $this->assertFalse((bool) $withoutConfig->has_config);
    }

    public function test_provider_is_unique_per_tenant(): void
    {
        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
        ]);

        $this->expectException(QueryException::class);
        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
        ]);
    }

    public function test_same_provider_allowed_across_different_tenants(): void
    {
        $otherTenant = Tenant::factory()->create();

        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
        ]);

        // Should not throw — different tenant.
        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $otherTenant->id,
        ]);

        $this->assertEquals(2, PaymentGateway::where('provider', PaymentGatewayProviderCode::COD->value)->count());
    }

    public function test_gateway_update_cannot_claim_success_after_rejected_deactivation(): void
    {
        $gateway = PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId, 'is_active' => 1]);
        PaymentGateway::updating(fn () => false);
        try {
            app(PaymentGatewayServiceInterface::class)->updateForTenant(['is_active' => 0], $gateway->id, $this->tenantId);
            $this->fail('A rejected gateway update must fail.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Unable to update the payment gateway.', $error->getMessage());
        }
        $this->assertTrue((bool) $gateway->fresh()->is_active);
    }

    public function test_rejected_gateway_insert_is_a_persistence_error(): void
    {
        PaymentGateway::creating(fn () => false);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unable to create the payment gateway.');
        app(PaymentGatewayServiceInterface::class)->createForTenant([
            'provider' => PaymentGatewayProvider::COD->value, 'label' => 'COD', 'is_active' => 1,
        ], $this->tenantId);
    }

    public function test_rejected_gateway_delete_is_never_reported_as_success(): void
    {
        $gateway = PaymentGateway::factory()->cod()->create(['tenant_id' => $this->tenantId, 'is_active' => 1]);
        PaymentGateway::deleting(fn () => false);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unable to delete the payment gateway.');
        app(PaymentGatewayServiceInterface::class)->deleteForTenant($gateway->id, $this->tenantId);
    }

    public function test_paymob_gateway_cannot_be_deleted_while_hosted_attempt_is_waiting_for_payment(): void
    {
        $paymob = PaymentGateway::factory()->paymob()->create(['tenant_id' => $this->tenantId, 'is_active' => 1]);
        $intent = PaymentIntent::create([
            'tenant_id' => $this->tenantId,
            'provider' => PaymentGatewayProvider::PAYMOB->value,
            'amount' => '12.00',
            'currency_id' => Currency::factory()->create()->id,
            'status' => PaymentIntentStatus::REQUIRES_ACTION,
        ]);

        $gatewayService = app(PaymentGatewayServiceInterface::class);
        $this->expectException(\InvalidArgumentException::class);
        $gatewayService->deleteForTenant($paymob->id, $this->tenantId);
    }
}
