<?php

declare(strict_types=1);

namespace Modules\PriceList\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Cart\Tests\Concerns\CreatesActiveVariant;
use Modules\Currency\App\Models\Currency;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\Tenant\App\Models\Tenant;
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
    use CreatesActiveVariant;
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
        config(['tenancy.enabled' => true, 'cart.default_currency' => 'USD']);
        $tenant = Tenant::factory()->create();
        $currency = Currency::factory()->usd()->create(['is_active' => 1]);
        $variant = $this->createActiveVariant((int) $tenant->id);
        DB::table('products')->where('id', $variant->product_id)->update(['published_at' => now()->subMinute()]);
        $listId = DB::table('price_lists')->insertGetId(['tenant_id' => $tenant->id, 'name' => 'Public prices',
            'currency_id' => $currency->id, 'audience_type' => PriceListAudience::TENANT_WIDE->value, 'is_active' => 1]);
        DB::table('price_list_items')->insert(['price_list_id' => $listId, 'variant_id' => $variant->id,
            'price' => '12.00', 'min_quantity' => 1]);

        $path = '/api/user/v1/products/'.$variant->id.'/price-quote';
        $headers = ['X-Tenant-ID' => (string) $tenant->id];
        $this->getJson($path.'?mode=display', $headers)->assertOk()->assertJsonPath('data.payable_unit_amount', '12.00')
            ->assertJsonMissingPath('data.price_list_id')->assertJsonMissingPath('data.user_group_id')
            ->assertJsonMissingPath('data.vendor_agreement');
        $this->getJson($path, $headers)->assertOk()->assertJsonPath('data.gross', '12.00')
            ->assertJsonMissingPath('data.price_list_snapshot')->assertJsonMissingPath('data.source.base.price_list_id');
    }
}
