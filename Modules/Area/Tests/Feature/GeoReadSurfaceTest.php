<?php

declare(strict_types=1);

namespace Modules\Area\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Contract for the three read-only geography surfaces (Tenant / Vendor / User).
 *
 * These surfaces used to be nine byte-identical controllers; they now share
 * Modules\Area\App\Http\Controllers\Concerns\GeoReadController. This test pins
 * the behaviour that shared base must preserve:
 *
 *   1. Every list endpoint returns the same {data, pagination} envelope — the
 *      Vendor collections previously omitted pagination entirely.
 *   2. Inactive reference records are never readable, on any surface. The
 *      tenant guard bypasses App\Scopes\ActiveScope, so show() enforces this
 *      explicitly rather than relying on the scope.
 *   3. The public (user-api) surface stays unauthenticated while the tenant and
 *      vendor surfaces stay behind their guard.
 */
class GeoReadSurfaceTest extends TestCase
{
    use RefreshDatabase;

    private int $activeCountryId;

    private int $inactiveCountryId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->activeCountryId = $this->seedCountry('US', 1);
        $this->inactiveCountryId = $this->seedCountry('ZZ', 0);
    }

    private function seedCountry(string $code, int $isActive): int
    {
        DB::table('countries')->insert([
            'code' => $code,
            'phone_code' => '1',
            'longitude' => '0.0000000',
            'latitude' => '0.0000000',
            'is_active' => $isActive,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('countries')->where('code', $code)->value('id');
    }

    public function test_reference_query_geography_filters_are_specific_to_the_requested_resource(): void
    {
        $base = '/api/user/v1/area/';
        foreach ([
            'countries?currency_id[]=2&perPage=0' => ['currencyId', 'per_page'],
            'states?country_id[]=1&search[]=bad' => ['countryId', 'search'],
            'cities?countryId=bad&state_id=-1&page=0' => ['countryId', 'stateId', 'page'],
            'cities/country/1?per_page[]=15' => ['per_page'],
            'cities/state/2?page=0' => ['page'],
            'states/country/1?page[]=1' => ['page'],
        ] as $query => $fields) {
            $this->getJson($base.$query)->assertUnprocessable()->assertJsonValidationErrors($fields)
                ->assertJsonPath('success', false)->assertJsonPath('statusCode', 422);
        }
        $this->getJson($base.'countries?stateId[]=ignored&isActive=0&perPage=250')
            ->assertOk()->assertJsonPath('data.pagination.per_page', 100)
            ->assertJsonPath('data.pagination.total', 1);
        $this->getJson($base.'countries?page=2&perPage=1')->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson($base.'countries?perPage=1')->assertOk()->assertJsonPath('data.data.0.code', 'US');
    }

    public function test_reference_query_geography_parent_aliases_restrict_results_and_do_not_pollute_the_default_page(): void
    {
        foreach ([$this->activeCountryId, $this->inactiveCountryId] as $countryId) {
            DB::table('states')->insert(['country_id' => $countryId, 'code' => 'S'.$countryId, 'is_active' => true]);
        }
        $base = '/api/user/v1/area/states';
        foreach (['countryId', 'country_id'] as $field) {
            $this->getJson($base.'?'.$field.'='.$this->activeCountryId)->assertOk()
                ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.data.0.country_id', $this->activeCountryId);
        }
        $this->getJson($base)->assertOk()->assertJsonPath('data.pagination.total', 2);
    }

    public function test_reference_query_geography_route_ids_are_numeric(): void
    {
        foreach (['countries/bad', 'cities/state/1abc', 'states/country/abc', 'cities/country/abc'] as $path) {
            $this->getJson('/api/user/v1/area/'.$path)->assertNotFound();
        }
    }

    public function test_reference_query_geography_admin_selectors_keep_permissions_and_validate_inputs(): void
    {
        $base = '/api/admin/v1/area/';
        $this->getJson($base.'cities/list-dropdown?search[]=bad')->assertUnauthorized();
        $this->actingAs(Admin::factory()->withPermissions(['countries.show', 'states.show', 'cities.show'])->create(), 'admin-api');
        foreach (['countries', 'states', 'cities'] as $resource) {
            $this->getJson($base.$resource.'/list-dropdown?search[]=bad&perPage=0')
                ->assertUnprocessable()->assertJsonValidationErrors(['search', 'per_page']);
        }
        foreach (['states/country/1', 'cities/country/1', 'cities/state/1'] as $path) {
            $this->getJson($base.$path.'?page=0&perPage[]=2')->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
            $this->getJson($base.$path)->assertOk()->assertJsonPath('data.pagination.per_page', 10);
        }
    }

    public function test_public_country_list_returns_the_shared_pagination_envelope(): void
    {
        $response = $this->getJson('/api/user/v1/area/countries');

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [
                'data',
                'pagination' => ['total', 'per_page', 'current_page', 'last_page', 'from', 'to'],
            ],
        ]);
    }

    public function test_public_country_list_excludes_inactive_records(): void
    {
        $response = $this->getJson('/api/user/v1/area/countries');

        $response->assertOk();

        $codes = collect($response->json('data.data'))->pluck('code')->all();

        $this->assertContains('US', $codes);
        $this->assertNotContains('ZZ', $codes, 'Inactive countries must not appear in the public list.');
    }

    public function test_public_show_returns_404_for_an_inactive_country(): void
    {
        $this->getJson('/api/user/v1/area/countries/'.$this->activeCountryId)->assertOk();

        $this->getJson('/api/user/v1/area/countries/'.$this->inactiveCountryId)
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_public_show_returns_404_for_a_missing_country(): void
    {
        $this->getJson('/api/user/v1/area/countries/999999')->assertNotFound();
    }

    #[DataProvider('guardedSurfaceEndpoints')]
    public function test_guarded_surfaces_reject_unauthenticated_requests(string $uri): void
    {
        $this->getJson($uri)->assertUnauthorized();
    }

    public static function guardedSurfaceEndpoints(): array
    {
        return [
            'tenant countries' => ['/api/tenant/v1/area/countries'],
            'tenant states' => ['/api/tenant/v1/area/states'],
            'tenant cities' => ['/api/tenant/v1/area/cities'],
            'vendor countries' => ['/api/vendor/v1/area/countries'],
            'vendor states' => ['/api/vendor/v1/area/states'],
            'vendor cities' => ['/api/vendor/v1/area/cities'],
        ];
    }

    #[DataProvider('publicListEndpoints')]
    public function test_public_list_endpoints_are_reachable_without_authentication(string $uri): void
    {
        $this->getJson($uri)->assertOk();
    }

    public static function publicListEndpoints(): array
    {
        return [
            'countries' => ['/api/user/v1/area/countries'],
            'states' => ['/api/user/v1/area/states'],
            'cities' => ['/api/user/v1/area/cities'],
            'states by country' => ['/api/user/v1/area/states/country/1'],
            'cities by country' => ['/api/user/v1/area/cities/country/1'],
            'cities by state' => ['/api/user/v1/area/cities/state/1'],
        ];
    }
}
