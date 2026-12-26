<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

final class SettlementReadQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_history_checks_access_and_missing_payout_before_pagination(): void
    {
        $payout = $this->payout(Tenant::factory()->create());
        $base = '/api/admin/v1/payouts/';
        $malformed = '/events?page[]=1&per_page=0';
        $this->getJson($base.$payout->id.$malformed)->assertUnauthorized();
        $this->actingAs(Admin::factory()->withPermissions(['commission.show'])->create(), 'admin-api');
        $this->getJson($base.$payout->id.$malformed)->assertForbidden();
        $this->actingAs(Admin::factory()->withPermissions(['payouts.reconcile'])->create(), 'admin-api');
        $this->getJson($base.'999'.$malformed)->assertNotFound();
        $this->assertHistory($base.$payout->id.'/events');
    }

    public function test_tenant_history_conceals_foreign_payout_before_pagination(): void
    {
        $tenant = Tenant::factory()->create();
        $owned = $this->payout($tenant);
        $other = $this->payout(Tenant::factory()->create());
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $actor = TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $this->actingAs($actor, 'tenant-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        $base = '/api/tenant/v1/payouts/';
        $this->getJson($base.$other->id.'/events?page=0&per_page[]=3&tenantId='.$other->tenant_id)->assertNotFound();
        $this->assertHistory($base.$owned->id.'/events');
    }

    public function test_vendor_flag_defaults_to_lines_and_checks_approved_workspace_and_ownership_first(): void
    {
        $tenant = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        TenantVendor::factory()->create([
            'tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => TenantVendorStatus::APPROVED,
        ]);
        $owned = $this->settlement($tenant, $vendor);
        $otherTenant = $this->settlement(Tenant::factory()->create(), $vendor);
        $otherVendor = $this->settlement($tenant, Vendor::factory()->create());
        $actor = VendorAdmin::factory()->forVendor($vendor->id)->create();
        $base = '/api/vendor/v1/settlements/';
        $url = $base.$owned->id;
        $this->actingAs($actor, 'vendor-api');
        $this->getJson($url.'?include_lines[]=bad')->assertNotFound();
        $this->withHeader('X-Tenant-ID', (string) $tenant->id);
        foreach ([$otherTenant, $otherVendor] as $other) {
            $this->getJson($base.$other->id.'?include_lines[]=1')->assertNotFound();
        }
        $this->getJson($url)->assertOk()->assertJsonPath('data.lines', [])->assertJsonPath('data.payouts', []);
        $this->getJson($url.'?include_lines=yes')->assertOk()->assertJsonPath('data.lines', []);
        foreach (['0', 'no', 'false', 'off'] as $flag) {
            $this->getJson($url.'?include_lines='.$flag)->assertOk()
                ->assertJsonMissingPath('data.lines')->assertJsonPath('data.payouts', []);
        }
        $this->getJson($url.'?includeLines=false')->assertOk()->assertJsonMissingPath('data.lines');
        foreach (['include_lines=bad', 'include_lines[]=1'] as $query) {
            $this->getJson($url.'?'.$query)->assertUnprocessable()->assertJsonValidationErrors('include_lines')
                ->assertJsonPath('success', false)->assertJsonPath('statusCode', 422);
        }
    }

    private function assertHistory(string $url): void
    {
        $this->getJson($url)->assertOk()->assertJsonPath('data.pagination.per_page', 15);
        $this->getJson($url.'?page=0&per_page[]=1')->assertUnprocessable()
            ->assertJsonValidationErrors(['page', 'per_page'])->assertJsonPath('success', false)->assertJsonPath('statusCode', 422);
        $this->getJson($url.'?page[]=1&perPage=0')->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        $this->getJson($url.'?perPage=250&page=2')->assertOk()
            ->assertJsonPath('data.pagination.per_page', 100)->assertJsonPath('data.pagination.current_page', 2);
    }

    private function payout(Tenant $tenant): Payout
    {
        $statement = $this->settlement($tenant, Vendor::factory()->create());

        return Payout::factory()->create([
            'tenant_id' => $tenant->id, 'vendor_id' => $statement->vendor_id, 'currency_id' => $statement->currency_id,
            'settlement_id' => $statement->id, 'vendor_payout_account_id' => null,
        ]);
    }

    private function settlement(Tenant $tenant, Vendor $vendor): Settlement
    {
        return Settlement::factory()->create([
            'tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'currency_id' => Currency::factory()->create()->id,
        ]);
    }
}
