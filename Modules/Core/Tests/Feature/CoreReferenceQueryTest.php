<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Admin\App\Models\Admin;
use Modules\Core\Tests\Concerns\InteractsWithApprovedVendorWorkspace;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

final class CoreReferenceQueryTest extends TestCase
{
    use InteractsWithApprovedVendorWorkspace, RefreshDatabase;

    public function test_reference_query_tenant_dropdowns_and_reference_lists_validate_scoped_keys(): void
    {
        $tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $staff = TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]);
        $this->actingAs($staff, 'tenant-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        foreach ([
            'area/states?countryId[]=1' => 'countryId',
            'area/cities?state_id[]=1' => 'stateId',
            'colors?title[]=x' => 'title',
            'tags?search[]=x' => 'search',
            'currencies/list-dropdown?search[]=x' => 'search',
            'category/categories/list-dropdown?exclude_subtree_id[]=3' => 'excludeSubtreeId',
            'taxes/list-dropdown?country_id[]=1' => 'countryId',
        ] as $query => $field) {
            $this->getJson('/api/tenant/v1/'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
    }

    public function test_reference_query_vendor_lists_validate_workspace_inputs_and_keep_currencies_active_only(): void
    {
        $actor = $this->vendorAdmin(['vendor.currencies.show']);
        $this->actingAs($actor, 'vendor-api')->withHeaders($this->approvedTenantHeader());
        foreach ([
            'area/countries?currencyId[]=1' => 'currencyId',
            'currencies/list-dropdown?perPage[]=2' => 'per_page',
            'category/categories?parentId[]=1' => 'parentId',
            'category/categories/tree?parent_id[]=1' => 'parent_id',
            'taxes?per_page=0' => 'per_page',
        ] as $query => $field) {
            $this->getJson('/api/vendor/v1/'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $active = Currency::factory()->create(['is_active' => 1]);
        Currency::factory()->create(['is_active' => 0]);
        $this->getJson('/api/vendor/v1/currencies/list-dropdown?isActive=0&perPage=7')->assertOk()
            ->assertJsonPath('data.pagination.per_page', 7)->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.id', $active->id);
    }

    public function test_reference_query_integer_detail_routes_reject_text_without_changing_numeric_bindings(): void
    {
        $shared = ['area/countries', 'area/states', 'area/cities', 'brands', 'category/categories', 'currencies', 'faqs', 'faq-categories', 'taxes'];
        foreach (['admin' => ['colors', 'tags'], 'tenant' => [], 'vendor' => ['colors'], 'user' => []] as $guard => $extra) {
            foreach ([...$shared, ...$extra] as $resource) {
                $base = '/api/'.$guard.'/v1/'.$resource.'/';
                $route = Route::getRoutes()->match(Request::create($base.'42'));
                $this->assertSame('show', $route->getActionMethod(), $base);
                $this->assertSame(['42'], array_values($route->parameters()), $base);
                $this->getJson($base.'42extra')->assertNotFound();
            }
        }
    }

    public function test_reference_query_colors_and_tags_validate_before_filtering(): void
    {
        $base = '/api/user/v1/';
        $this->withHeader('X-Tenant-ID', (string) Tenant::factory()->create()->id);
        $this->getJson($base.'colors?search[]=bad&title[]=x&code[]=x&page=0')->assertUnprocessable()
            ->assertJsonValidationErrors(['search', 'title', 'code', 'page']);
        $this->getJson($base.'tags?search[]=x&perPage=0')->assertUnprocessable()
            ->assertJsonValidationErrors(['search', 'per_page']);
        $this->getJson($base.'tags?isActive=0')->assertOk()->assertJsonPath('data.pagination.per_page', 10);
        $this->getJson($base.'colors?perPage=200')->assertOk()->assertJsonPath('data.pagination.per_page', 100);
    }

    public function test_reference_query_queue_operations_use_wire_status_and_bounded_names(): void
    {
        $base = '/api/admin/v1/queue-operations';
        $this->getJson($base.'?queue[]=bad')->assertUnauthorized();
        $this->actingAs(Admin::factory()->withPermissions(['queue-operations.show'])->create(), 'admin-api');
        $this->getJson($base.'?queue[]=bad&status[]=failed')->assertUnprocessable()
            ->assertJsonValidationErrors(['queue', 'status'])->assertJsonPath('success', false)->assertJsonPath('statusCode', 422);
        $this->getJson($base.'?queue=bad%20name&status=5')->assertUnprocessable()
            ->assertJsonValidationErrors(['queue', 'status']);
        $this->getJson($base.'?queue='.str_repeat('a', 129))->assertUnprocessable()->assertJsonValidationErrors('queue');
        $this->getJson($base.'?queue=exports:retry.1&status=failed')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_reference_query_admin_color_and_tag_dropdowns_validate_their_own_fields(): void
    {
        $this->actingAs(Admin::factory()->withPermissions(['colors.show', 'tags.show', 'faq-categories.show'])->create(), 'admin-api');
        $this->getJson('/api/admin/v1/faq-categories/list-dropdown?search[]=x&tenant_id[]=2')->assertUnprocessable()
            ->assertJsonValidationErrors(['search', 'tenantId']);
        $this->getJson('/api/admin/v1/colors/list-dropdown?title[]=x&code[]=x&perPage=0')->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'code', 'per_page']);
        $this->getJson('/api/admin/v1/tags/list-dropdown?is_active=nope&search[]=x')->assertUnprocessable()
            ->assertJsonValidationErrors(['isActive', 'search']);
    }
}
