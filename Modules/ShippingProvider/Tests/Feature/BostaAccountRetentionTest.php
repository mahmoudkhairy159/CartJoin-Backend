<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Enums\BostaBookingStatus;
use Modules\ShippingProvider\App\Models\BostaBooking;
use Modules\ShippingProvider\App\Models\BostaReturnPickup;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class BostaAccountRetentionTest extends TestCase
{
    use RefreshDatabase;

    private const string TENANT_PROVIDERS = '/api/tenant/v1/shipping-providers/';

    private const string ADMIN_PROVIDERS = '/api/admin/v1/shipping-providers/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true, 'shippingprovider.bosta.enabled' => false]);
        Http::preventStrayRequests();
        Http::fake([]);
    }

    #[DataProvider('evidenceSources')]
    public function test_retained_evidence_blocks_tenant_and_admin_deletion_while_reads_and_replay_survive(string $source): void
    {
        $tenant = Tenant::factory()->create();
        $operator = $this->operator($tenant);
        $provider = ShippingProvider::create(['code' => 'bosta', 'name' => 'Bosta retention fixture', 'status' => 1]);
        $binding = TenantShippingProvider::create(['tenant_id' => $tenant->id, 'provider_id' => $provider->id, 'is_active' => 1]);
        $this->actingAs($operator, 'tenant-api');
        $assertEvidence = $this->retainEvidence($binding, $operator, $source);
        $tenantUrl = self::TENANT_PROVIDERS.$provider->id;

        $this->deleteJson($tenantUrl)->assertUnprocessable()->assertJsonValidationErrors('provider');
        $this->postJson($tenantUrl.'/deactivate')->assertOk();
        $this->assertDatabaseHas('tenant_shipping_providers', ['id' => $binding->id, 'is_active' => 0]);
        $this->deleteJson($tenantUrl)->assertUnprocessable()->assertJsonValidationErrors('provider');
        $assertEvidence();

        auth('tenant-api')->forgetUser();
        $adminUrl = self::ADMIN_PROVIDERS.$provider->id;
        $this->actingAs($this->administrator(), 'admin-api');
        $this->putJson($adminUrl, ['code' => 'different-carrier'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->putJson($adminUrl, ['code' => 'bosta', 'name' => 'Updated carrier label', 'status' => 0])->assertOk();
        $this->deleteJson($adminUrl)->assertUnprocessable()->assertJsonValidationErrors('provider');
        $this->assertDatabaseHas('tenant_shipping_providers', ['id' => $binding->id, 'is_active' => 0]);
        $this->assertDatabaseHas('shipping_providers', ['id' => $provider->id, 'code' => 'bosta', 'name' => 'Updated carrier label', 'status' => 0]);
        Http::assertNothingSent();
    }

    public static function evidenceSources(): array
    {
        return [['outbound booking'], ['reverse pickup'], ['legacy remittance'], ['version 2 statement']];
    }

    public function test_only_the_bound_tenant_is_blocked_and_unused_providers_can_be_deleted(): void
    {
        $first = Tenant::factory()->create();
        $second = Tenant::factory()->create();
        $unused = ShippingProvider::create(['code' => 'other', 'name' => 'Unused provider', 'status' => 1]);
        $bosta = ShippingProvider::create(['code' => 'bosta', 'name' => 'Bosta retention fixture', 'status' => 1]);
        $bound = TenantShippingProvider::create(['tenant_id' => $first->id, 'provider_id' => $bosta->id, 'is_active' => 1]);
        $empty = TenantShippingProvider::create(['tenant_id' => $second->id, 'provider_id' => $bosta->id, 'is_active' => 1]);
        TenantShippingProvider::create(['tenant_id' => $second->id, 'provider_id' => $unused->id, 'is_active' => 1]);
        $owner = $this->operator($first);
        $this->actingAs($owner, 'tenant-api');
        $this->retainEvidence($bound, $owner, 'legacy remittance');

        $tenantUrl = self::TENANT_PROVIDERS.$bosta->id;
        $this->actingAs($this->operator($second), 'tenant-api')->deleteJson($tenantUrl)->assertOk();
        $this->deleteJson($tenantUrl)->assertNotFound();
        $this->assertDatabaseMissing('tenant_shipping_providers', ['id' => $empty->id]);
        $this->assertDatabaseHas('tenant_shipping_providers', ['id' => $bound->id]);

        auth('tenant-api')->forgetUser();
        $this->actingAs($this->administrator(), 'admin-api');
        $this->putJson(self::ADMIN_PROVIDERS.$unused->id, ['code' => 'renamed-carrier'])->assertOk();
        $this->assertDatabaseHas('shipping_providers', ['id' => $unused->id, 'code' => 'renamed-carrier']);
        $this->deleteJson(self::ADMIN_PROVIDERS.$unused->id)->assertOk();
        $this->assertDatabaseMissing('shipping_providers', ['id' => $unused->id]);
    }

    private function retainEvidence(TenantShippingProvider $binding, TenantAdmin $operator, string $source): \Closure
    {
        if ($source === 'legacy remittance') {
            $url = self::TENANT_PROVIDERS.'bosta/remittances';
            $command = ['binding_id' => $binding->id, 'rows' => [[
                'tracking_number' => 'UNLINKED-1', 'transfer_reference' => 'RETAINED-1',
                'collected_amount' => '50.00', 'fee_amount' => '1.00', 'net_amount' => '49.00', 'transferred_at' => '2025-02-11',
            ]]];
            $id = $this->postJson($url, $command)->assertOk()->assertJsonPath('data.0.replayed', false)->json('data.0.id');

            return function () use ($url, $command, $id): void {
                $this->getJson($url)->assertOk()->assertJsonPath('data.items.0.id', $id);
                $this->getJson($url.'?id[]=1&page=0&per_page[]=20')
                    ->assertUnprocessable()->assertJsonValidationErrors(['id', 'page', 'per_page']);
                $this->getJson($url.'?id='.$id.'&perPage=20')->assertOk()
                    ->assertJsonPath('data.items.0.id', $id)->assertJsonPath('data.pagination.per_page', 20);
                $this->postJson($url, $command)->assertOk()->assertJsonPath('data.0.replayed', true)->assertJsonPath('data.0.id', $id);
                $this->assertDatabaseCount('bosta_remittance_lines', 1);
            };
        }
        if ($source === 'version 2 statement') {
            $url = self::TENANT_PROVIDERS.'bosta/statements';
            $command = ['version' => 2, 'binding_id' => $binding->id, 'statement_reference' => 'STMT-RETAINED-1', 'rows' => [[
                'line_reference' => 'LINE-1', 'tracking_number' => 'UNLINKED-1', 'type' => 'transfer',
                'currency' => 'EGP', 'occurred_at' => '2025-02-11', 'amount' => '49.00',
            ]]];
            $id = $this->postJson($url, $command)->assertOk()->json('data.batch_id');

            return function () use ($url, $command, $id): void {
                $this->postJson($url, $command)->assertOk()->assertJsonPath('data.batch_id', $id);
                $this->assertDatabaseCount('bosta_statement_batches', 1);
            };
        }

        $order = Order::factory()->create([
            'tenant_id' => $binding->tenant_id, 'user_id' => null, 'currency_id' => Currency::factory()->create()->id,
        ]);
        if ($source === 'reverse pickup') {
            $return = ReturnRequest::create([
                'tenant_id' => $order->tenant_id, 'order_id' => $order->id, 'return_number' => 'RETAINED-RMA', 'status' => ReturnStatus::APPROVED,
            ]);
            BostaReturnPickup::create([
                'tenant_id' => $order->tenant_id, 'order_id' => $order->id, 'return_id' => $return->id, 'outbound_booking_id' => 1,
                'binding_id' => $binding->id, 'actor_id' => $operator->id, 'reference' => (string) Str::uuid(),
                'status' => BostaBookingStatus::REVIEW, 'submitted_at' => now(),
            ]);

            return fn () => $this->getJson('/api/tenant/v1/returns/'.$return->id.'/bosta-pickup')->assertOk()
                ->assertJsonPath('data.status', 'review')->assertJsonPath('data.has_unresolved_pickup', true);
        }

        $shipment = Shipment::create(['tenant_id' => $order->tenant_id, 'order_id' => $order->id, 'status' => ShipmentStatus::PENDING]);
        BostaBooking::create([
            'tenant_id' => $order->tenant_id, 'shipment_id' => $shipment->id, 'provider_id' => $binding->provider_id,
            'binding_id' => $binding->id, 'actor_id' => $operator->id, 'reference' => (string) Str::uuid(),
            'district_id' => 'fixture', 'parcel_size' => 'SMALL', 'seal_fingerprint' => str_repeat('a', 64),
            'cod_due' => '0.00', 'status' => BostaBookingStatus::QUEUED, 'is_test' => false,
        ]);

        return fn () => $this->getJson('/api/tenant/v1/shipments/'.$shipment->id.'/bosta-booking')->assertOk()
            ->assertJsonPath('data.status', 'queued')->assertJsonPath('data.available', false);
    }

    private function operator(Tenant $tenant): TenantAdmin
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);

        return TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
    }

    private function administrator(): Admin
    {
        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['shipping-providers.destroy', 'shipping-providers.update'],
        ]);

        return Admin::factory()->create(['role_id' => $role->id]);
    }
}
