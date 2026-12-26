<?php

declare(strict_types=1);

namespace Modules\Shipping\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Shipping\App\Enums\ShippingMethodType;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Shipping\App\Models\ShippingRate;
use Modules\Shipping\App\Models\ShippingZone;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TenantShippingQueryTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/tenant/v1/';

    public static function invalidQueries(): array
    {
        return [
            'zones' => ['shipping/zones?is_active[]=0&search[]=x&page=0', ['isActive', 'search', 'page']],
            'methods' => ['shipping/methods?type=99&shippingZoneId=-1&sortBy[]=name&per_page=bad', ['type', 'shippingZoneId', 'sortBy', 'per_page']],
            'rates' => ['shipping/rates?isFree=abc&shipping_method_id[]=4&amountRange[]=7&amountRange[]=x&sort_direction[]=desc', ['isFree', 'shippingMethodId', 'amountRange.1', 'sortDirection']],
            'shipments' => ['shipments?status=999&order_id[]=2&attentionOnly=untrue&date_range[]=2026-06-22&date_range[]=2026-06-21', ['status', 'orderId', 'attentionOnly']],
            'date order' => ['shipments?dateRange[]=2026-06-22&dateRange[]=2026-06-21', ['dateRange.1']],
        ];
    }

    #[DataProvider('invalidQueries')]
    public function test_shipping_read_rejects_invalid_fields_after_authentication(string $query, array $keys): void
    {
        $this->getJson(self::API.$query)->assertUnauthorized();
        $this->staff(Tenant::factory()->create());
        $this->getJson(self::API.$query)->assertUnprocessable()->assertJsonPath('success', false)
            ->assertJsonPath('statusCode', 422)->assertJsonValidationErrors($keys);
    }

    public function test_shipping_read_normalizes_flags_aliases_dates_and_respects_page_contracts(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $inactive = ShippingZone::create(['tenant_id' => $tenant->id, 'is_active' => 0]);
        ShippingZone::create(['tenant_id' => $tenant->id, 'is_active' => 1]);
        ShippingZone::create(['tenant_id' => $other->id, 'is_active' => 0]);
        $this->staff($tenant);
        $day = $inactive->created_at->toDateString();
        $this->getJson(self::API.'shipping/zones?isActive=false&tenantId='.$other->id.'&date_range[]='.$day.'&date_range[]='.$day)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.data.0.id', $inactive->id);
        $this->getJson(self::API.'shipping/zones?is_active=0&per_page=2')->assertOk()
            ->assertJsonPath('data.pagination.per_page', 15)->assertJsonPath('data.data.0.id', $inactive->id);
        $this->getJson(self::API.'shipping/methods?type=1&is_active=true&sort_by=sortOrder&sort_direction=ASC&perPage=4')
            ->assertOk()->assertJsonPath('data.pagination.per_page', 4);
        $this->getJson(self::API.'shipping/rates?shippingMethodId=1&isFree=0&amount_range[]=0&amount_range[]=15.50&per_page=250')
            ->assertOk()->assertJsonPath('data.pagination.per_page', 100);
        $this->getJson(self::API.'shipments?status=1&attention_only=false&per_page=1')
            ->assertOk()->assertJsonPath('data.pagination.per_page', 15);
    }

    public function test_shipping_read_keeps_method_sorting_and_rate_filters_under_the_selected_parent(): void
    {
        $tenant = Tenant::factory()->create();
        $zone = ShippingZone::create(['tenant_id' => $tenant->id]);
        $method = ['tenant_id' => $tenant->id, 'shipping_zone_id' => $zone->id, 'type' => ShippingMethodType::FLAT_RATE];
        $first = ShippingMethod::create([...$method, 'sort_order' => 1]);
        $second = ShippingMethod::create([...$method, 'sort_order' => 2]);
        ShippingMethod::create([...$method, 'type' => ShippingMethodType::PICKUP, 'sort_order' => 0]);
        $rate = ['tenant_id' => $tenant->id, 'shipping_method_id' => $first->id, 'is_free' => 0, 'rate' => '12.34'];
        $selected = ShippingRate::create($rate);
        ShippingRate::create([...$rate, 'shipping_method_id' => $second->id]);
        ShippingRate::create([...$rate, 'rate' => '0.00', 'is_free' => 1]);
        ShippingRate::create([...$rate, 'rate' => '16.00']);
        $this->staff($tenant);
        $this->getJson(self::API.'shipping/methods?type='.ShippingMethodType::FLAT_RATE->value.'&shipping_zone_id='.$zone->id.'&sort_by=sortOrder&sort_direction=ASC')
            ->assertOk()->assertJsonPath('data.pagination.total', 2)->assertJsonPath('data.data.0.id', $first->id);
        $this->getJson(self::API.'shipping/rates?shipping_method_id='.$first->id.'&is_free=false&amount_range[]=0&amount_range[]=12.34')
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.data.0.id', $selected->id);
    }

    private function staff(Tenant $tenant): void
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->actingAs(TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]), 'tenant-api');
    }
}
