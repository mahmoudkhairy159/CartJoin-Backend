<?php

declare(strict_types=1);

namespace Modules\Search\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductTranslation;
use Modules\Product\App\Models\ProductVariant;
use Modules\Search\App\Jobs\LogSearchQueryJob;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * REQ-037-001 / REQ-037-003 — storefront product search.
 *
 * Covers guest access via X-Tenant-ID, tenant scoping, published-only
 * visibility, and name-above-description relevance ordering.
 */
class SearchControllerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Tenant $inactiveTenant;

    private Product $nameMatch;

    private Product $descriptionMatch;

    private Product $draft;

    private Product $otherTenantProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'SEARCH-TENANT',
            'email' => 'search-tenant@example.test',
            'phone' => '+6100000100',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'SEARCH-TENANT-B',
            'email' => 'search-tenant-b@example.test',
            'phone' => '+6100000102',
            'is_active' => 1,
        ]);

        $this->inactiveTenant = Tenant::create([
            'code' => 'SEARCH-INACTIVE',
            'email' => 'search-inactive@example.test',
            'phone' => '+6100000101',
            'is_active' => 0,
        ]);

        // Created oldest-first so the repository's default `created_at desc`
        // ordering would return the description match first. Only relevance
        // ordering can put the name match on top.
        $this->nameMatch = $this->createProduct(
            tenant: $this->tenantA,
            name: 'Wireless Mouse',
            sku: 'SKU-SEARCH-1',
            description: 'A comfortable pointing device.',
            createdAt: '2026-01-01 10:00:00',
        );

        $this->descriptionMatch = $this->createProduct(
            tenant: $this->tenantA,
            name: 'Ergonomic Keyboard',
            sku: 'SKU-SEARCH-2',
            description: 'Pairs nicely with any wireless mouse.',
            createdAt: '2026-01-02 10:00:00',
        );

        $this->draft = $this->createProduct(
            tenant: $this->tenantA,
            name: 'Unreleased Mouse Pad',
            sku: 'SKU-SEARCH-3',
            description: 'Not for sale yet.',
            createdAt: '2026-01-03 10:00:00',
            status: ProductStatus::DRAFT,
        );

        $this->otherTenantProduct = $this->createProduct(
            tenant: $this->tenantB,
            name: 'Tenant B Mouse',
            sku: 'SKU-SEARCH-4',
            description: 'Belongs to another tenant.',
            createdAt: '2026-01-04 10:00:00',
        );
    }

    private function createProduct(
        Tenant $tenant,
        string $name,
        string $sku,
        string $description,
        string $createdAt,
        ProductStatus $status = ProductStatus::ACTIVE,
    ): Product {
        $product = Product::create([
            'tenant_id' => $tenant->id,
            'type' => ProductType::SIMPLE->value,
            'status' => $status->value,
            'sku' => $sku,
            // `name`, `slug` and `description` are translated attributes.
            // Passing `slug` alone made astrotomic write a translation row
            // for the current locale with a null `name`, which the NOT NULL
            // column refused before the explicit translation below ever ran.
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => $description,
            'published_at' => $status === ProductStatus::ACTIVE ? now()->subDay() : null,
        ]);

        $product->forceFill(['created_at' => $createdAt])->save();

        // published() requires at least one active variant priced above zero.
        ProductVariant::create([
            'product_id' => $product->id,
            'tenant_id' => $tenant->id,
            'sku' => $sku.'-V1',
            'price' => 49.99,
            'is_active' => 1,
        ]);

        return $product;
    }

    private function searchEndpoint(): string
    {
        return '/api/user/v1/search/products';
    }

    private function search(string $queryString, ?int $tenantId = null): TestResponse
    {
        $uri = $this->searchEndpoint().'?'.$queryString;

        if ($tenantId !== null) {
            return $this->withHeader('X-Tenant-ID', (string) $tenantId)->getJson($uri);
        }

        return $this->getJson($uri);
    }

    /**
     * ApiResponseTrait nests the collection under `data`, and
     * ProductCollection adds its own `data`/`pagination` keys inside that.
     *
     * @return array<int, int>
     */
    private function returnedProductIds(TestResponse $response): array
    {
        return array_map(
            static fn (array $row): int => (int) $row['id'],
            $response->json('data.data') ?? []
        );
    }

    // ─── Guest access (happy path) ─────────────────────────────────────────

    public function test_guest_with_valid_tenant_header_returns_200(): void
    {
        $response = $this->search('q=mouse', $this->tenantA->id);

        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    public function test_guest_search_returns_matching_products(): void
    {
        $response = $this->search('q=mouse', $this->tenantA->id);

        $response->assertOk();

        $ids = $this->returnedProductIds($response);

        $this->assertContains($this->nameMatch->id, $ids);
        $this->assertContains($this->descriptionMatch->id, $ids);
    }

    /**
     * Guards the regression where relevance() replaced the whole select list,
     * hydrating models without their own columns.
     */
    public function test_search_results_expose_real_product_columns(): void
    {
        $response = $this->search('q=mouse', $this->tenantA->id);

        $response->assertOk();

        $first = $response->json('data.data.0');

        $this->assertNotNull($first['id'] ?? null);
        $this->assertNotNull($first['sku'] ?? null);
        $this->assertNotNull($first['name'] ?? null);
        $this->assertNotNull($first['price_range']['min'] ?? null);
    }

    // ─── REQ-037-003: relevance ordering ──────────────────────────────────

    public function test_name_match_ranks_above_description_only_match(): void
    {
        $response = $this->search('q=mouse', $this->tenantA->id);

        $response->assertOk();

        $ids = $this->returnedProductIds($response);

        $namePosition = array_search($this->nameMatch->id, $ids, true);
        $descriptionPosition = array_search($this->descriptionMatch->id, $ids, true);

        $this->assertNotFalse($namePosition);
        $this->assertNotFalse($descriptionPosition);
        $this->assertLessThan(
            $descriptionPosition,
            $namePosition,
            'Name match must outrank a description-only match (REQ-037-003).'
        );
    }

    // ─── Tenant isolation & publishability ────────────────────────────────

    public function test_search_excludes_other_tenants_products(): void
    {
        $response = $this->search('q=mouse', $this->tenantA->id);

        $response->assertOk();
        $this->assertNotContains($this->otherTenantProduct->id, $this->returnedProductIds($response));
    }

    public function test_search_excludes_unpublished_products(): void
    {
        $response = $this->search('q=mouse', $this->tenantA->id);

        $response->assertOk();
        $this->assertNotContains($this->draft->id, $this->returnedProductIds($response));
    }

    public function test_search_cannot_be_widened_by_a_body_supplied_tenant_id(): void
    {
        $response = $this->search('q=mouse&tenantId='.$this->tenantB->id, $this->tenantA->id);

        $response->assertOk();
        $this->assertNotContains($this->otherTenantProduct->id, $this->returnedProductIds($response));
    }

    public function test_search_with_no_matches_returns_empty_paginated_set(): void
    {
        $response = $this->search('q=zzzznomatch', $this->tenantA->id);

        $response->assertOk();
        $this->assertSame([], $response->json('data.data'));
        $this->assertSame(0, $response->json('data.pagination.total'));
    }

    // ─── Missing/invalid header → 404 ─────────────────────────────────────

    public function test_guest_without_tenant_header_returns_404(): void
    {
        $this->search('q=mouse')->assertNotFound();
    }

    public function test_guest_with_non_numeric_tenant_header_returns_404(): void
    {
        $this->withHeader('X-Tenant-ID', 'abc')
            ->getJson($this->searchEndpoint().'?q=mouse')
            ->assertNotFound();
    }

    public function test_guest_with_nonexistent_tenant_header_returns_404(): void
    {
        $this->search('q=mouse', 999999)->assertNotFound();
    }

    public function test_guest_with_inactive_tenant_header_returns_404(): void
    {
        $this->search('q=mouse', $this->inactiveTenant->id)->assertNotFound();
    }

    /**
     * Anti-enumeration: every unresolvable tenant looks the same.
     */
    public function test_unresolvable_tenant_responses_are_indistinguishable(): void
    {
        $missing = $this->search('q=mouse');
        $nonexistent = $this->search('q=mouse', 999999);
        $inactive = $this->search('q=mouse', $this->inactiveTenant->id);

        $this->assertSame($missing->json(), $nonexistent->json());
        $this->assertSame($missing->json(), $inactive->json());
    }

    // ─── Authenticated user ────────────────────────────────────────────────

    public function test_authenticated_user_searches_the_selected_store(): void
    {
        $user = User::create([
            'name' => 'Search User',
            'email' => 'search-user@example.test',
            'password' => 'Sup3rSecret!1',
            'tenant_id' => $this->tenantA->id,
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $response = $this->actingAs($user, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson($this->searchEndpoint().'?q=mouse');

        $response->assertOk();
        $this->assertContains($this->nameMatch->id, $this->returnedProductIds($response));
    }

    // ─── Validation ────────────────────────────────────────────────────────

    public function test_missing_query_parameter_returns_422(): void
    {
        $response = $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson($this->searchEndpoint());

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['q']);
    }

    public function test_query_exceeds_max_length_returns_422(): void
    {
        $this->search('q='.str_repeat('a', 256), $this->tenantA->id)
            ->assertUnprocessable();
    }

    // ─── Job dispatch ─────────────────────────────────────────────────────

    public function test_search_dispatches_log_search_query_job(): void
    {
        Queue::fake();

        $this->search('q=mouse', $this->tenantA->id)->assertOk();

        Queue::assertPushed(LogSearchQueryJob::class, function (LogSearchQueryJob $job): bool {
            return $job->tenantId === $this->tenantA->id
                && $job->query === 'mouse'
                && $job->resultCount === 2;
        });
    }
}
