<?php

declare(strict_types=1);

namespace Modules\Product\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Product\App\Models\Attribute;
use Modules\Product\App\Models\AttributeGroup;
use Modules\Product\App\Models\AttributeValue;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * `attribute_values` has no timestamp columns, yet the base list sorted by
 * `created_at` by default and the base whitelist accepts `created_at` and
 * `updated_at`. Both paths raised an SQL error, so the list never answered.
 *
 * The repository now falls back to the key for a model without timestamps,
 * for the default sort and for an explicit timestamp sort alike.
 */
class AttributeValueIndexSortingTest extends TestCase
{
    use RefreshDatabase;

    private TenantAdmin $tenantAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $tenant = Tenant::create([
            'code' => 'AV-SORT',
            'email' => 'av-sort@example.test',
            'phone' => '+6100000031',
            'is_active' => 1,
        ]);

        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
        ]);

        $this->tenantAdmin = TenantAdmin::factory()->create([
            'tenant_id' => $tenant->id,
            'role_id' => $role->id,
            'name' => 'Attribute Admin',
            'email' => 'av-sort-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $group = AttributeGroup::create(['tenant_id' => $tenant->id, 'sort_order' => 1]);
        $attribute = Attribute::create([
            'tenant_id' => $tenant->id,
            'attribute_group_id' => $group->id,
            'type' => 1,
            'is_filterable' => 1,
            'is_required' => 0,
        ]);

        foreach ([3, 1, 2] as $order) {
            AttributeValue::create(['attribute_id' => $attribute->id, 'sort_order' => $order]);
        }
    }

    public function test_scoped_values_inherit_parent_ownership_on_every_operation_in_arabic(): void
    {
        $own = AttributeValue::firstOrFail();
        $tenant = Tenant::factory()->create();
        $group = AttributeGroup::create(['tenant_id' => $tenant->id, 'sort_order' => 1]);
        $attribute = Attribute::create([
            'tenant_id' => $tenant->id,
            'attribute_group_id' => $group->id,
            'type' => 1,
            'is_filterable' => 1,
            'is_required' => 0,
        ]);
        $foreign = AttributeValue::create(['attribute_id' => $attribute->id, 'sort_order' => 7]);
        $path = '/api/tenant/v1/product/attribute-values';
        $this->actingAs($this->tenantAdmin, 'tenant-api')->withHeader('Accept-Language', 'ar');
        $this->getJson($path)->assertOk()->assertJsonCount(3, 'data')->assertJsonMissing(['id' => $foreign->id]);
        $this->getJson($path.'/'.$foreign->id)->assertNotFound();
        $this->putJson($path.'/'.$foreign->id, ['sort_order' => 0])->assertNotFound();
        $this->putJson($path.'/'.$foreign->id, ['sort_order' => 2])->assertNotFound();
        $this->deleteJson($path.'/'.$foreign->id)->assertNotFound();
        $this->assertDatabaseHas('attribute_values', ['id' => $foreign->id, 'sort_order' => 7]);

        $this->getJson($path.'/'.$own->id)->assertOk()->assertJsonPath('data.id', $own->id);
        $this->putJson($path.'/'.$own->id, ['sort_order' => 9])->assertOk();
        $this->assertDatabaseHas('attribute_values', ['id' => $own->id, 'sort_order' => 9]);
        $this->deleteJson($path.'/'.$own->id)->assertOk();
        $this->assertDatabaseMissing('attribute_values', ['id' => $own->id]);
    }

    public function test_default_listing_answers_without_a_timestamp_column(): void
    {
        $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->getJson('/api/tenant/v1/product/attribute-values')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_timestamp_sort_falls_back_instead_of_failing(): void
    {
        $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->getJson('/api/tenant/v1/product/attribute-values?sortBy=createdAt&sortDirection=asc')
            ->assertOk();
    }

    public function test_sort_order_column_sorts(): void
    {
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->getJson('/api/tenant/v1/product/attribute-values?sortBy=sortOrder&sortDirection=asc')
            ->assertOk();

        $rows = $response->json('data.data') ?? $response->json('data.items') ?? $response->json('data');
        $orders = array_map(static fn (array $row): int => (int) $row['sort_order'], $rows);
        $this->assertSame([1, 2, 3], $orders);
    }
}
