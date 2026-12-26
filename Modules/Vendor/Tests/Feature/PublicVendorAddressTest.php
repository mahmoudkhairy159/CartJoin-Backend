<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Contracts\VendorAddressServiceInterface;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Enums\VendorAddressType;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorAddress;
use RuntimeException;
use Tests\TestCase;

final class PublicVendorAddressTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/user/v1/vendor-addresses';

    private Vendor $vendor;
    private Tenant $tenant;
    private VendorAddress $office;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true]);
        $this->tenant = Tenant::factory()->create(['code' => 'private-store-code']);
        $this->vendor = Vendor::factory()->create(['email' => 'private-vendor@example.test', 'phone' => '01231010101']);
        TenantVendor::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id]);
        $this->office = VendorAddress::create([
            'vendor_id' => $this->vendor->id, 'tenant_id' => $this->tenant->id,
            'type' => VendorAddressType::OFFICE, 'line1' => 'River Road', 'line2' => 'Suite 4',
            'postal_code' => 'AB123', 'phone' => '01111111119',
        ]);
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id);
    }

    public function test_vendor_read_query_validates_public_search_without_exposing_owner_contact_details(): void
    {
        $url = '/api/user/v1/vendors';
        $this->getJson($url.'?search[]=private&page=0&perPage=bad')->assertUnprocessable()
            ->assertJsonPath('success', false)->assertJsonPath('statusCode', 422)->assertJsonValidationErrors(['search', 'page', 'per_page']);
        foreach ([$this->vendor->email, $this->vendor->phone, $this->tenant->code] as $private) {
            $this->getJson($url.'?search='.urlencode($private))->assertOk()->assertJsonPath('data.pagination.total', 0);
        }
        $this->getJson($url.'?search='.urlencode($this->vendor->slug).'&perPage=3')->assertOk()
            ->assertJsonPath('data.pagination.per_page', 3)->assertJsonPath('data.pagination.total', 1);

        $this->vendor->update(['slug' => str_repeat('a', 100)]);
        $this->getJson($url.'?search='.urlencode('  '.str_repeat('a', 100).'ignored'))->assertOk()
            ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.data.0.id', $this->vendor->id);
    }

    public function test_public_search_uses_visible_address_fields_only_and_staff_keep_contact_search(): void
    {
        $url = self::URL.'?vendor_id='.$this->vendor->id;
        foreach (['river', 'Suite 4', 'AB123'] as $term) {
            $this->getJson($url.'&search='.urlencode($term))->assertOk()
                ->assertJsonPath('data.data.0.id', $this->office->id)
                ->assertJsonMissingPath('data.data.0.phone')->assertJsonMissingPath('data.data.0.tenant_id');
        }
        foreach ([$this->office->phone, $this->vendor->email, $this->vendor->phone, $this->tenant->code] as $hidden) {
            $this->getJson($url.'&search='.urlencode($hidden))->assertOk()->assertJsonPath('data.pagination.total', 0);
        }
        self::assertTrue(VendorAddress::query()->filter(['search' => $this->office->phone])->whereKey($this->office->id)->exists());
    }

    public function test_literal_search_keeps_vendor_store_and_public_type_constraints(): void
    {
        $global = VendorAddress::create([
            'vendor_id' => $this->vendor->id, 'type' => VendorAddressType::RETURNS, 'line1' => 'Unit 10%_!',
        ]);
        foreach ([
            ['tenant_id' => Tenant::factory()->create()->id],
            ['type' => VendorAddressType::WAREHOUSE],
            ['vendor_id' => Vendor::factory()->create()->id],
        ] as $override) {
            VendorAddress::create([...$global->only('vendor_id', 'type', 'line1'), ...$override]);
        }
        $url = self::URL.'?vendor_id='.$this->vendor->id;
        foreach (['%', '_', '!'] as $term) {
            $this->getJson($url.'&search='.urlencode($term))->assertOk()
                ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $global->id);
        }
        $this->getJson($url.'&type='.VendorAddressType::OFFICE->value)->assertOk()
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $this->office->id);
        $this->vendor->update(['is_active' => 0]);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.data');
        $this->vendor->update(['is_active' => 1]);
        TenantVendor::where('vendor_id', $this->vendor->id)->update(['status' => TenantVendorStatus::PENDING->value]);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson(self::URL.'/'.$global->id)->assertNotFound()->assertJsonMissingPath('errors');
    }

    public function test_malformed_public_filters_are_rejected_before_querying(): void
    {
        $this->getJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors('vendor_id');
        $this->getJson(self::URL.'?vendor_id[]=1&search[]=x&type[]=3&page[]=1&per_page[]=2')
            ->assertUnprocessable()->assertJsonPath('success', false)->assertJsonPath('statusCode', 422)
            ->assertJsonValidationErrors(['vendor_id', 'search', 'type', 'page', 'per_page']);
        $this->getJson(self::URL.'?vendor_id=0&type=99&page=0&per_page=-1&search='.str_repeat('x', 101))
            ->assertUnprocessable()->assertJsonValidationErrors(['vendor_id', 'search', 'type', 'page', 'per_page']);
    }

    public function test_public_failures_never_expose_internal_messages(): void
    {
        $this->mock(VendorAddressServiceInterface::class, function ($service): void {
            $service->shouldReceive('listPublicByVendorForTenant', 'findOnePublicForTenant')
                ->andThrow(new RuntimeException('private-storage-detail'));
        });
        foreach ([self::URL.'?vendor_id='.$this->vendor->id, self::URL.'/'.$this->office->id] as $url) {
            $this->getJson($url)->assertStatus(500)->assertJsonPath('statusCode', 500)
                ->assertDontSee('private-storage-detail');
        }
    }
}
