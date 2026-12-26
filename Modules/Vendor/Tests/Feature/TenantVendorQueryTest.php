<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TenantVendorQueryTest extends TestCase
{
    use RefreshDatabase;

    public static function malformedQueries(): array
    {
        return [
            'memberships' => ['tenant-vendors?status=9&vendor_id[]=42&per_page=0', ['status', 'vendorId', 'per_page']],
            'addresses' => ['vendor-addresses?type=unknown&country_id=0&search[]=test', ['type', 'countryId', 'search']],
            'payouts' => ['vendor-payout-accounts?provider[]=test&vendorId=-2&is_verified=maybe', ['provider', 'vendorId', 'isVerified']],
        ];
    }

    #[DataProvider('malformedQueries')]
    public function test_vendor_read_query_errors_are_scoped_to_authenticated_tenant_staff(string $query, array $fields): void
    {
        $url = '/api/tenant/v1/'.$query;
        $this->getJson($url)->assertUnauthorized();
        $this->staff(Tenant::factory()->create());
        $this->getJson($url)->assertUnprocessable()->assertJsonValidationErrors($fields)
            ->assertJsonPath('success', false)->assertJsonPath('statusCode', 422);
    }

    public function test_vendor_read_query_uses_tenant_ownership_and_management_aliases(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        $selected = TenantVendor::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id]);
        TenantVendor::factory()->create(['tenant_id' => $other->id, 'vendor_id' => $vendor->id]);
        TenantVendor::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => Vendor::factory()->create()->id]);
        $this->staff($tenant);
        $this->getJson('/api/tenant/v1/tenant-vendors?status='.TenantVendorStatus::APPROVED->value.'&vendor_id='.$vendor->id.'&tenantId='.$other->id.'&perPage=3')
            ->assertOk()->assertJsonPath('data.pagination.per_page', 3)->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.id', $selected->id);
        $this->getJson('/api/tenant/v1/vendor-payout-accounts?provider=stripe&isVerified=false&per_page=250')
            ->assertOk()->assertJsonPath('data.pagination.per_page', 100);
        $this->getJson('/api/tenant/v1/vendor-addresses?type=3&countryId=1')->assertOk();
    }

    public function test_foreign_association_is_hidden_in_arabic_across_reads_and_writes(): void
    {
        $tenant = Tenant::factory()->create();
        $foreign = TenantVendor::factory()->create([
            'tenant_id' => Tenant::factory()->create()->id,
            'vendor_id' => Vendor::factory()->create()->id,
            'status' => TenantVendorStatus::PENDING,
            'commission_percentage' => '8.00',
        ]);
        $this->staff($tenant);
        $this->withHeader('Accept-Language', 'ar');
        $url = '/api/tenant/v1/tenant-vendors/'.$foreign->id;

        foreach ([
            $this->getJson($url),
            $this->postJson($url.'/approve'),
            $this->postJson($url.'/commission', ['commission_percentage' => '5.00']),
        ] as $response) {
            $response->assertNotFound()->assertJsonPath('statusCode', 404)
                ->assertJsonPath('message', __('vendor::app.tenant.vendors.not-found', [], 'ar'))
                ->assertJsonMissingPath('errors');
        }
        self::assertSame(TenantVendorStatus::PENDING, $foreign->refresh()->status);
        self::assertSame('8.00', (string) $foreign->commission_percentage);
    }

    private function staff(Tenant $tenant): void
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->actingAs(TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]), 'tenant-api');
    }
}
