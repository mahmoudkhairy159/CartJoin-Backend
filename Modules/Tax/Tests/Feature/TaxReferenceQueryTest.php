<?php

declare(strict_types=1);

namespace Modules\Tax\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class TaxReferenceQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_reference_query_tax_list_requires_a_buyer_and_positive_pagination(): void
    {
        $url = '/api/user/v1/taxes';
        $this->getJson($url.'?page=0')->assertUnauthorized();
        $tenant = Tenant::factory()->create();
        $this->actingAs(User::factory()->create(['tenant_id' => $tenant->id]), 'user-api')
            ->withHeader('X-Tenant-ID', (string) $tenant->id);
        $this->getJson($url.'?page=0&perPage[]=1')->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        $this->getJson($url.'?perPage=250&tenant_id=999')->assertOk()->assertJsonPath('data.pagination.per_page', 100);
    }

    public function test_reference_query_tax_dropdown_validates_the_approved_fields(): void
    {
        $this->actingAs(Admin::factory()->withPermissions(['taxes.show'])->create(), 'admin-api');
        $this->getJson('/api/admin/v1/taxes/list-dropdown?countryId[]=2&isActive=maybe&per_page=0')
            ->assertUnprocessable()->assertJsonValidationErrors(['countryId', 'isActive', 'per_page']);
    }
}
