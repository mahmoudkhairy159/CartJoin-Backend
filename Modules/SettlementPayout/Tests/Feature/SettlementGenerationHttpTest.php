<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class SettlementGenerationHttpTest extends TestCase
{
    use RefreshDatabase;

    public function test_guarded_generation_rejects_future_close_and_hides_unapproved_workspace(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19T12:00:00Z'));
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 'all']);
        $admin = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id, 'is_active' => 1]);
        $vendor = Vendor::factory()->create();
        $currency = Currency::factory()->create();
        $body = ['vendor_id' => $vendor->id, 'currency_id' => $currency->id,
            'from' => '2026-11-01T00:00:00Z', 'to' => '2026-12-01T00:00:00Z'];
        $this->actingAs($admin, 'tenant-api')->postJson('/api/tenant/v1/settlements/generate', $body)
            ->assertStatus(422)->assertJsonStructure(['errors' => ['to'], 'message', 'statusCode']);
        $body['to'] = '2026-11-19T00:00:00Z';
        $this->actingAs($admin, 'tenant-api')->postJson('/api/tenant/v1/settlements/generate', $body)->assertNotFound();
        self::assertDatabaseCount('settlements', 0);
        self::assertDatabaseCount('settlement_lines', 0);
    }

    public function test_correction_uses_statement_scope_and_can_be_replayed_without_another_posting(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 'all']);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id, 'is_active' => 1]);
        $vendor = Vendor::factory()->create();
        $otherVendor = Vendor::factory()->create();
        $currency = Currency::factory()->create();
        DB::table('tenant_vendors')->insert([
            ['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2],
            ['tenant_id' => $tenant->id, 'vendor_id' => $otherVendor->id, 'status' => 2],
        ]);
        $statement = Settlement::factory()->closed()->create([
            'tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'currency_id' => $currency->id,
        ]);
        $url = '/api/tenant/v1/settlements/'.$statement->id.'/adjust';
        $payload = ['amount' => '5.00', 'reason' => 'Statement correction', 'idempotency_key' => 'statement-correction'];
        $this->actingAs($actor, 'tenant-api')->withHeader('X-Tenant-ID', (string) $tenant->id);

        $this->postJson($url, $payload + ['vendor_id' => $otherVendor->id])->assertNotFound();
        $id = $this->postJson($url, $payload)->assertCreated()->json('data.adjustment_id');
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('data.adjustment_id', $id);
        $this->assertDatabaseHas('commission_adjustments', ['id' => $id, 'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id, 'currency_id' => $currency->id, 'source_settlement_id' => $statement->id]);
        $this->assertDatabaseCount('commission_adjustments', 1);
        $this->assertSame('0.00', (string) $statement->fresh()->net_amount);
    }
}
