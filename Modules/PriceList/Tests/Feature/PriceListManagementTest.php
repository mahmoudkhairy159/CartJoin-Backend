<?php

declare(strict_types=1);

namespace Modules\PriceList\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Cart\Tests\Concerns\CreatesActiveVariant;
use Modules\Currency\App\Models\Currency;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\UserGroup;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

final class PriceListManagementTest extends TestCase
{
    use CreatesActiveVariant;
    use RefreshDatabase;

    private const TENANT_ROUTE = '/api/tenant/v1/price-lists';

    private const ADMIN_ROUTE = '/api/admin/v1/price-lists';

    public function test_public_creation_requires_intent_and_partial_date_edits_validate_the_stored_window(): void
    {
        $tenant = Tenant::factory()->create();
        $currency = Currency::factory()->create(['is_active' => 1]);
        $this->asTenantStaff($tenant);
        $input = [
            'name' => 'Scheduled list',
            'currency_id' => $currency->id,
            'valid_from' => '2099-04-10',
            'valid_to' => '2099-04-11',
        ];

        $this->postJson(self::TENANT_ROUTE, $input)->assertUnprocessable()->assertJsonValidationErrors('audience_type');
        $id = $this->postJson(self::TENANT_ROUTE, $input + ['audience_type' => PriceListAudience::TENANT_WIDE->value])
            ->assertCreated()->assertJsonPath('data.revision', 1)->json('data.id');

        $path = self::TENANT_ROUTE.'/'.$id;
        $this->getJson($path.'?include_items=0')->assertOk()
            ->assertJsonPath('data.audience_type', PriceListAudience::TENANT_WIDE->value)
            ->assertJsonPath('data.effective_state', 'scheduled')
            ->assertJsonPath('data.items_count', 0)->assertJsonMissingPath('data.items');

        $this->putJson($path, ['valid_from' => '2099-04-12', 'expected_revision' => 1])
            ->assertUnprocessable()->assertJsonPath('statusCode', 422);
        $this->putJson($path, ['priority' => 7, 'expected_revision' => 1])->assertOk()->assertJsonPath('data.revision', 2);
        $this->putJson($path, ['priority' => 8, 'expected_revision' => 1])
            ->assertConflict()->assertJsonPath('data.current_revision', 2);
        $this->assertDatabaseHas('price_lists', ['id' => $id, 'priority' => 7, 'revision' => 2]);
        $this->getJson($path.'?include_items=0')->assertOk()->assertJsonPath('data.valid_from', '2099-04-10');
    }

    public function test_item_writes_are_atomic_revisioned_and_preserve_omitted_thresholds(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $list = $this->list($tenant);
        $foreignList = $this->list($otherTenant);
        $first = $this->createActiveVariant($tenant->id);
        $second = $this->createActiveVariant($tenant->id);
        $foreign = $this->createActiveVariant($otherTenant->id);
        $this->asTenantStaff($tenant);
        $path = self::TENANT_ROUTE.'/'.$list->id.'/items';
        $line = ['variant_id' => $first->id, 'price' => '9.50', 'min_quantity' => 5];

        $this->getJson(self::TENANT_ROUTE.'/'.$foreignList->id.'/items')->assertNotFound();
        $this->postJson($path, ['items' => [$line, ['variant_id' => $foreign->id, 'price' => '7.00']]])
            ->assertUnprocessable()->assertJsonValidationErrors('items.1.variant_id');
        $this->postJson($path, ['items' => [$line, $line]])->assertUnprocessable()->assertJsonValidationErrors('items.1.variant_id');
        $this->postJson($path, ['items' => [[...$line, 'price' => '9.501']]])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.price');
        $this->assertDatabaseCount('price_list_items', 0);

        $this->postJson($path, ['expected_revision' => 1, 'items' => [$line]])->assertOk()->assertJsonPath('data.revision', 2);
        $itemId = $this->getJson($path.'?include_revision=1')->assertOk()->assertJsonPath('data.revision', 2)
            ->assertJsonPath('data.page.pagination.total', 1)->json('data.page.data.0.id');
        $this->postJson($path, ['expected_revision' => 2, 'items' => [
            ['variant_id' => $second->id, 'price' => '8.00', 'create_only' => true],
            [...$line, 'create_only' => true],
        ]])->assertUnprocessable()->assertJsonValidationErrors('items.1.variant_id');
        $this->assertDatabaseMissing('price_list_items', ['price_list_id' => $list->id, 'variant_id' => $second->id]);

        $this->postJson($path, ['items' => [['variant_id' => $first->id, 'price' => '7.00']]])
            ->assertOk()->assertJsonPath('data.revision', 3);
        $this->assertDatabaseHas('price_list_items', ['id' => $itemId, 'price' => '7.00', 'min_quantity' => 5]);
        $currency = Currency::factory()->create(['is_active' => 1]);
        $this->putJson(self::TENANT_ROUTE.'/'.$list->id, ['currency_id' => $currency->id, 'expected_revision' => 3])
            ->assertUnprocessable()->assertJsonValidationErrors('currency_id');

        $this->deleteJson($path.'/'.$itemId.'?expected_revision=2')->assertConflict()->assertJsonPath('data.current_revision', 3);
        $this->deleteJson($path.'/'.$itemId.'?expected_revision=3')->assertOk()->assertJsonPath('data.revision', 4);
        $this->deleteJson($path.'/'.$itemId.'?expected_revision=4')->assertNotFound();
    }

    public function test_admin_detail_and_item_pages_include_labels_and_keep_the_old_embed(): void
    {
        $tenant = Tenant::factory()->create(['en' => ['name' => 'Demo merchant', 'slug' => 'demo-merchant']]);
        $group = UserGroup::create(['tenant_id' => $tenant->id, 'name' => 'Wholesale']);
        $list = $this->list($tenant, ['user_group_id' => $group->id, 'audience_type' => PriceListAudience::CUSTOMER_GROUP]);
        foreach (array_chunk(range(1, 205), 50) as $variants) {
            DB::table('price_list_items')->insert(array_map(fn (int $id): array => [
                'price_list_id' => $list->id, 'variant_id' => $id, 'price' => '9.75',
            ], $variants));
        }

        $path = self::ADMIN_ROUTE.'/'.$list->id;
        $this->getJson($path.'/items')->assertUnauthorized();
        $denied = Role::create(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => []]);
        $this->actingAs(Admin::factory()->create(['role_id' => $denied->id]), 'admin-api')->getJson($path.'/items')->assertForbidden();
        $showOnly = Role::create(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => ['price_lists.show']]);
        $this->actingAs(Admin::factory()->create(['role_id' => $showOnly->id]), 'admin-api')->getJson($path)->assertForbidden();
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => ['price_lists.show', 'tenants.cross-tenant']]);
        $this->actingAs(Admin::factory()->create(['role_id' => $role->id]), 'admin-api');

        $this->getJson($path.'?include_items=0')->assertOk()
            ->assertJsonPath('data.tenant_name', 'Demo merchant')
            ->assertJsonPath('data.user_group_name', 'Wholesale')
            ->assertJsonPath('data.items_count', 205)->assertJsonMissingPath('data.items');
        $this->getJson($path)->assertOk()->assertJsonCount(205, 'data.items');
        $this->getJson($path.'/items?per_page=200&page=3')->assertOk()
            ->assertJsonPath('data.pagination.per_page', 100)
            ->assertJsonPath('data.pagination.total', 205)
            ->assertJsonPath('data.data.0.variant_id', 201)
            ->assertJsonCount(5, 'data.data');
    }

    private function asTenantStaff(Tenant $tenant): void
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $this->actingAs(TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]), 'tenant-api');
    }

    private function list(Tenant $tenant, array $overrides = []): PriceList
    {
        $currency = Currency::factory()->create(['is_active' => 1]);

        return PriceList::create($overrides + [
            'tenant_id' => $tenant->id,
            'name' => 'Test list',
            'currency_id' => $currency->id,
            'audience_type' => PriceListAudience::TENANT_WIDE,
        ]);
    }
}
