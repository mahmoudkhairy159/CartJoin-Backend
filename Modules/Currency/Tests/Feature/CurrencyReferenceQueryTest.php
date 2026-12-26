<?php

declare(strict_types=1);

namespace Modules\Currency\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Tests\TestCase;

final class CurrencyReferenceQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_reference_query_currency_activation_requires_a_numeric_id(): void
    {
        $this->actingAs(Admin::factory()->withPermissions(['currencies.update'])->create(), 'admin-api');
        foreach (['activate', 'deactivate'] as $action) {
            $this->postJson('/api/admin/v1/currencies/12abc/'.$action)->assertNotFound();
        }
    }

    public function test_reference_query_currency_dropdowns_validate_pagination_and_search_after_authentication(): void
    {
        $path = '/api/admin/v1/currencies/list-dropdown';
        $this->getJson($path.'?per_page=0')->assertUnauthorized();
        $this->actingAs(Admin::factory()->withPermissions(['currencies.show'])->create(), 'admin-api');
        $this->getJson($path.'?search[]=bad&per_page=0&is_active=maybe')->assertUnprocessable()
            ->assertJsonValidationErrors(['search', 'per_page', 'isActive']);
        $this->getJson($path.'?perPage=3')->assertOk()->assertJsonPath('data.pagination.per_page', 3);
    }
}
