<?php

declare(strict_types=1);

namespace Modules\Search\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Search\App\Jobs\LogSearchQueryJob;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * Search storefront controller tests.
 *
 * Validates:
 *   1. Guest + valid X-Tenant-ID → 200 with product results.
 *   2. Guest + missing X-Tenant-ID → 404.
 *   3. Guest + invalid X-Tenant-ID → 404.
 *   4. Guest + inactive tenant → 404.
 *   5. Authenticated user (user-api guard) → 200 via user's tenant_id.
 *   6. Missing q parameter → 422 validation error.
 *   7. Search dispatches LogSearchQueryJob.
 */
class SearchControllerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Tenant $inactiveTenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'SEARCH-TENANT',
            'email' => 'search-tenant@example.test',
            'phone' => '+6100000100',
            'is_active' => 1,
        ]);

        $this->inactiveTenant = Tenant::create([
            'code' => 'SEARCH-INACTIVE',
            'email' => 'search-inactive@example.test',
            'phone' => '+6100000101',
            'is_active' => 0,
        ]);
    }

    private function searchEndpoint(): string
    {
        return '/api/user/v1/search/products';
    }

    // ─── Guest access (happy path) ─────────────────────────────────────────

    public function test_guest_with_valid_tenant_header_returns_200(): void
    {
        $response = $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson($this->searchEndpoint().'?q=widget');

        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    // ─── Missing/invalid header → 404 ─────────────────────────────────────

    public function test_guest_without_tenant_header_returns_404(): void
    {
        $response = $this->getJson($this->searchEndpoint().'?q=widget');

        $response->assertNotFound();
    }

    public function test_guest_with_non_numeric_tenant_header_returns_404(): void
    {
        $response = $this->withHeader('X-Tenant-ID', 'abc')
            ->getJson($this->searchEndpoint().'?q=widget');

        $response->assertNotFound();
    }

    public function test_guest_with_nonexistent_tenant_header_returns_404(): void
    {
        $response = $this->withHeader('X-Tenant-ID', '999999')
            ->getJson($this->searchEndpoint().'?q=widget');

        $response->assertNotFound();
    }

    public function test_guest_with_inactive_tenant_header_returns_404(): void
    {
        $response = $this->withHeader('X-Tenant-ID', (string) $this->inactiveTenant->id)
            ->getJson($this->searchEndpoint().'?q=widget');

        $response->assertNotFound();
    }

    // ─── Authenticated user ────────────────────────────────────────────────

    public function test_authenticated_user_searches_via_their_tenant(): void
    {
        $user = User::create([
            'name' => 'Search User',
            'email' => 'search-user@example.test',
            'password' => 'Sup3rSecret!1',
            'tenant_id' => $this->tenant->id,
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $response = $this->actingAs($user, 'user-api')
            ->getJson($this->searchEndpoint().'?q=widget');

        $response->assertOk();
    }

    // ─── Validation ────────────────────────────────────────────────────────

    public function test_missing_query_parameter_returns_422(): void
    {
        $response = $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson($this->searchEndpoint());

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['q']);
    }

    public function test_query_exceeds_max_length_returns_422(): void
    {
        $longQuery = str_repeat('a', 256);

        $response = $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson($this->searchEndpoint().'?q='.$longQuery);

        $response->assertUnprocessable();
    }

    // ─── Job dispatch ─────────────────────────────────────────────────────

    public function test_search_dispatches_log_search_query_job(): void
    {
        Queue::fake();
        Queue::assertNothingPushed();

        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson($this->searchEndpoint().'?q=widget')
            ->assertOk();

        Queue::assertPushed(LogSearchQueryJob::class);
    }
}
