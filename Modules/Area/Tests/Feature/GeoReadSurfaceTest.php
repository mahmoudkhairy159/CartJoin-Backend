<?php

declare(strict_types=1);

namespace Modules\Area\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
