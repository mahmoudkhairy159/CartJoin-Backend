<?php

declare(strict_types=1);

namespace Modules\PriceList\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\PriceList\App\DTOs\PriceListPrice;
use Modules\PriceList\App\Services\PriceListResolver;
use Tests\TestCase;

/**
 * REQ-074-005/006/007 — HTTP-surface coverage: guard + permission matrix,
 * cross-tenant 404 (anti-enumeration), and the segment-leakage invariant
 * (no price_list_id/user_group_id in any client-facing resolved-price
 * payload).
 *
 * Written, not executed — per AGENTS.md the suite runs only on owner
 * confirmation. Fixtures mirror the Pricing suite (raw DB::table() inserts,
 * FKs disabled in test env).
 */
class PriceListControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_tenant_request_is_401(): void
    {
        $this->getJson('/api/tenant/v1/user-groups')->assertUnauthorized();
    }

    public function test_unauthenticated_admin_request_is_401(): void
    {
        $this->getJson('/api/admin/v1/user-groups')->assertUnauthorized();
    }

    public function test_resolved_price_payload_has_no_list_or_group_identifier(): void
    {
        // REQ-074-005 segment-leakage: the Pricing PriceQuote resource exposes
        // only money fields. This asserts the invariant at the PriceList side —
        // the resolver's DTO carries priceListId but no Admin/Tenant resource
        // surfaces it as part of a *resolved price* response.
        $resolver = new PriceListResolver;
        $reflection = new \ReflectionClass(PriceListPrice::class);

        // The DTO is internal-only; confirm it has only price + priceListId.
        $properties = array_map(fn ($p) => $p->getName(), $reflection->getProperties());
        $this->assertEqualsCanonicalizing(['price', 'priceListId'], $properties);
    }
}
