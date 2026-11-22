<?php

declare(strict_types=1);

namespace Modules\PriceList\Tests\Feature;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\PriceList\App\Contracts\PriceListResolverInterface;
use Modules\PriceList\App\Contracts\ContractCatalogInterface;
use Modules\PriceList\App\Contracts\UserGroupServiceInterface;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Services\PriceListPolicy;
use Modules\Pricing\App\Contracts\StaffPriceListPreviewInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Tenant\App\Models\Tenant;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

/**
 * REQ-074-001/002/003/004 — verifies the three defects the 036-pricing-audit
 * documented for a follow-up spec are closed:
 *   1. Currency resolution (`currency_id` resolved from `currencies.code`,
 *      not the non-existent `currency` column).
 *   2. User→group resolution (groups resolved internally from `$userId`; the
 *      always-null `userGroupId` gap is gone).
 *   3. `min_quantity` gating.
 *   4. Expiry drops out immediately (validity window checked at resolution).
 *
 * Fixtures use raw DB::table() inserts with hardcoded ids, matching the rest
 * of the Pricing suite (foreign keys are disabled in the test env).
 */
class PriceListResolverTest extends TestCase
{
    use RefreshDatabase;

    private int $tenantId = 740;

    private int $variantId = 740;

    private int $currencyId = 740;

    private int $groupId = 740;

    private int $memberUserId = 741;

    private int $otherUserId = 742;

    private int $listId = 740;

    protected function setUp(): void
    {
        parent::setUp();

        config(['pricelist.priority_tenants' => (string) $this->tenantId]);

        DB::table('tenants')->insert([
            'id' => $this->tenantId,
            'code' => 'TEN-PL',
            'type' => 1,
            'is_active' => 1,
            'email' => 'pl@test.local',
            'phone' => '+10000000740',
        ]);

        DB::table('currencies')->insert([
            'id' => $this->currencyId,
            'code' => 'USD',
            'symbol' => '$',
            'exchange_rate' => 1.000000,
            'is_active' => 1,
        ]);

        DB::table('currencies')->insert([
            'id' => $this->currencyId + 1,
            'code' => 'EUR',
            'symbol' => '€',
            'exchange_rate' => 0.900000,
            'is_active' => 1,
        ]);

        DB::table('user_groups')->insert([
            'id' => $this->groupId,
            'tenant_id' => $this->tenantId,
            'name' => 'Wholesale',
            'description' => 'Wholesale customers',
            'is_default' => 0,
        ]);

        DB::table('users')->insert(['id' => $this->memberUserId, 'tenant_id' => $this->tenantId, 'username' => 'wholesale-buyer']);
        DB::table('tenant_customers')->insert(['tenant_id' => $this->tenantId, 'user_id' => $this->memberUserId]);
        DB::table('products')->insert([
            'id' => $this->variantId, 'tenant_id' => $this->tenantId,
            'status' => ProductStatus::ACTIVE->value, 'published_at' => now()->subDay(),
        ]);
        DB::table('product_variants')->insert([
            'id' => $this->variantId, 'product_id' => $this->variantId, 'tenant_id' => $this->tenantId,
            'sku' => 'PL-740', 'price' => '12.00', 'is_active' => 1,
        ]);

        // Member is in the group; other user is not.
        DB::table('user_group_members')->insert([
            ['user_group_id' => $this->groupId, 'user_id' => $this->memberUserId,
                'tenant_customer_id' => DB::table('tenant_customers')->where('tenant_id', $this->tenantId)
                    ->where('user_id', $this->memberUserId)->value('id')],
        ]);

        DB::table('price_lists')->insert([
            'id' => $this->listId,
            'tenant_id' => $this->tenantId,
            'user_group_id' => $this->groupId,
            'audience_type' => PriceListAudience::CUSTOMER_GROUP->value,
            'name' => 'Wholesale Prices',
            'currency_id' => $this->currencyId,
            'is_active' => 1,
            'valid_from' => now()->subDay()->toDateString(),
            'valid_to' => now()->addWeek()->toDateString(),
        ]);

        DB::table('price_list_items')->insert([
            'id' => 740,
            'price_list_id' => $this->listId,
            'variant_id' => $this->variantId,
            'price' => 8.00,
            'min_quantity' => 10,
        ]);
    }

    private function resolve(?int $userId, int $quantity, string $currency = 'USD', ?DateTimeInterface $at = null): ?string
    {
        $result = $this->app->make(PriceListResolverInterface::class)->resolve(
            variantId: $this->variantId,
            tenantId: $this->tenantId,
            currency: $currency,
            userId: $userId,
            quantity: $quantity,
            evaluatedAt: $at ?? now(),
        );

        return $result?->price;
    }

    public function test_member_below_min_quantity_returns_null(): void
    {
        // REQ-074-003: quantity 5 < min_quantity 10.
        $this->assertNull($this->resolve($this->memberUserId, 5));
    }

    public function test_member_at_min_quantity_returns_override(): void
    {
        // REQ-074-001/002/003: member, currency matches, qty meets threshold.
        $this->assertSame('8.00', $this->resolve($this->memberUserId, 10));
    }

    public function test_non_member_returns_null(): void
    {
        // REQ-074-002: user not in the group never sees the override.
        $this->assertNull($this->resolve($this->otherUserId, 10));
    }

    public function test_guest_returns_null_for_group_scoped_list(): void
    {
        // REQ-074-002: null userId resolves no group-scoped list.
        $this->assertNull($this->resolve(null, 10));
    }

    public function test_currency_mismatch_returns_null(): void
    {
        // REQ-074-001: the list is USD; an EUR context must not match.
        $this->assertNull($this->resolve($this->memberUserId, 10, 'EUR'));
    }

    public function test_expired_list_never_applies(): void
    {
        // REQ-074-004: move valid_to to yesterday and re-resolve.
        DB::table('price_lists')->where('id', $this->listId)->update([
            'valid_to' => now()->subDay()->toDateString(),
        ]);

        $this->assertNull($this->resolve($this->memberUserId, 10));
    }

    public function test_future_list_never_applies(): void
    {
        // REQ-074-004: valid_from in the future.
        DB::table('price_lists')->where('id', $this->listId)->update([
            'valid_from' => now()->addWeek()->toDateString(),
            'valid_to' => now()->addMonth()->toDateString(),
        ]);

        $this->assertNull($this->resolve($this->memberUserId, 10));
    }

    public function test_tenant_wide_list_applies_to_any_authenticated_user(): void
    {
        DB::table('price_lists')->insert([
            'id' => $this->listId + 1,
            'tenant_id' => $this->tenantId,
            'user_group_id' => null,
            'audience_type' => PriceListAudience::TENANT_WIDE->value,
            'name' => 'Tenant Wide',
            'currency_id' => $this->currencyId,
            'is_active' => 1,
            'valid_from' => null,
            'valid_to' => null,
        ]);
        DB::table('price_list_items')->insert([
            'id' => 741,
            'price_list_id' => $this->listId + 1,
            'variant_id' => $this->variantId,
            'price' => 9.50,
            'min_quantity' => 1,
        ]);

        $this->assertSame('9.50', $this->resolve($this->otherUserId, 1));
        $this->assertSame('9.50', $this->resolve(null, 1));
    }

    public function test_private_audience_takes_precedence_over_a_newer_public_list(): void
    {
        $this->insertList(PriceListAudience::TENANT_WIDE, '6.00', priority: 100);

        $this->assertSame('8.00', $this->resolve($this->memberUserId, 10));
        $this->assertSame('6.00', $this->resolve(null, 10));
    }

    public function test_newer_lists_without_an_eligible_item_do_not_shadow_the_old_price(): void
    {
        config(['pricelist.priority_tenants' => '']);
        $this->insertList(PriceListAudience::CUSTOMER_GROUP, '6.00', minQuantity: 20, priority: 100);
        $this->insertList(PriceListAudience::CUSTOMER_GROUP, priority: 200);

        $this->assertSame('8.00', $this->resolve($this->memberUserId, 10));
        $this->assertSame('6.00', $this->resolve($this->memberUserId, 20));
    }

    public function test_equal_audiences_choose_priority_then_newest_list(): void
    {
        $this->insertList(PriceListAudience::CUSTOMER_GROUP, '7.00', priority: 50);
        $this->insertList(PriceListAudience::CUSTOMER_GROUP, '6.00', priority: 50);
        $this->insertList(PriceListAudience::CUSTOMER_GROUP, '5.00', priority: 1);

        $this->assertSame('6.00', $this->resolve($this->memberUserId, 10));
    }

    public function test_legacy_mode_preserves_selection_order_but_keeps_unclassified_prices_private(): void
    {
        config([
            'pricelist.priority_tenants' => '',
            'pricelist.legacy_group_selection_tenants' => (string) $this->tenantId,
        ]);
        $this->insertList(PriceListAudience::TENANT_WIDE, '7.00');
        $this->insertList(null, '5.00');

        $this->assertSame('7.00', $this->resolve(null, 10));
        $this->assertSame('7.00', $this->resolve($this->memberUserId, 10));
    }

    public function test_an_unclassified_legacy_list_has_no_eligible_buyer(): void
    {
        $legacy = $this->insertList(null, '5.00');

        $this->assertNull($this->resolve(null, 10));
        $this->assertSame('8.00', $this->resolve($this->memberUserId, 10));
        $this->assertSame('review_required', app(PriceListPolicy::class)->effectiveState(PriceList::findOrFail($legacy)));
    }

    public function test_private_price_requires_current_registered_membership(): void
    {
        DB::table('tenant_customers')->where('tenant_id', $this->tenantId)->where('user_id', $this->memberUserId)->update(['blocked' => 1]);
        $this->assertNull($this->resolve($this->memberUserId, 10));

        DB::table('tenant_customers')->where('tenant_id', $this->tenantId)->where('user_id', $this->memberUserId)->update(['blocked' => 0]);
        DB::table('user_group_members')->where('user_group_id', $this->groupId)->where('user_id', $this->memberUserId)->delete();
        $this->assertNull($this->resolve($this->memberUserId, 10));
    }

    public function test_unpublished_variant_has_no_price_list_override(): void
    {
        DB::table('products')->where('id', $this->variantId)->update(['published_at' => null]);

        $this->assertNull($this->resolve($this->memberUserId, 10));
    }

    public function test_same_day_window_includes_the_last_moment_of_the_tenant_calendar_day(): void
    {
        DB::table('tenant_settings')->insert(['tenant_id' => $this->tenantId, 'timezone' => 'America/New_York']);
        DB::table('price_lists')->where('id', $this->listId)->update(['valid_from' => '2026-11-19', 'valid_to' => '2026-11-19']);
        $lastMoment = CarbonImmutable::parse('2026-11-20T04:59:59Z');
        $firstMoment = CarbonImmutable::parse('2026-11-19T05:00:00Z');

        $this->assertNull($this->resolve($this->memberUserId, 10, at: $firstMoment->subSecond()));
        $this->assertSame('8.00', $this->resolve($this->memberUserId, 10, at: $firstMoment));
        $this->assertSame('8.00', $this->resolve($this->memberUserId, 10, at: $lastMoment));
        $this->assertNull($this->resolve($this->memberUserId, 10, at: $lastMoment->addSecond()));
    }

    public function test_referenced_group_cannot_be_deleted(): void
    {
        $tenant = Tenant::findOrFail($this->tenantId);

        try {
            $tenant->run(fn () => app(UserGroupServiceInterface::class)->deleteOne($this->groupId));
            $this->fail('Expected the private list to block deletion.');
        } catch (ConflictHttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        $this->assertDatabaseHas('user_groups', ['id' => $this->groupId]);
        $this->assertNull($this->resolve(null, 10));
    }

    public function test_reconciliation_requires_a_reviewed_manifest_to_make_a_legacy_list_public(): void
    {
        $legacy = $this->insertList(null, '5.00');
        $manifest = tempnam(sys_get_temp_dir(), 'price-list-audiences-');
        $this->assertNotFalse($manifest);

        try {
            file_put_contents($manifest, json_encode([
                'tenant_id' => $this->tenantId,
                'public_lists' => [['id' => $legacy, 'revision' => 1]],
            ], JSON_THROW_ON_ERROR));
            $arguments = ['tenant' => $this->tenantId, '--manifest' => $manifest];

            $this->artisan('price-lists:reconcile-audiences', $arguments)->assertSuccessful();
            $this->assertNull($this->resolve(null, 10));

            DB::table('price_lists')->where('id', $legacy)->update(['legacy_user_group_id' => $this->groupId]);
            $this->artisan('price-lists:reconcile-audiences', [...$arguments, '--apply' => true])->assertFailed();
            $this->assertNull($this->resolve(null, 10));
            DB::table('price_lists')->where('id', $legacy)->update(['legacy_user_group_id' => null]);

            $this->artisan('price-lists:reconcile-audiences', [...$arguments, '--apply' => true])->assertSuccessful();
            $this->artisan('price-lists:reconcile-audiences', [...$arguments, '--apply' => true])->assertSuccessful();
            $this->assertSame('5.00', $this->resolve(null, 10));
            $this->assertDatabaseHas('price_lists', ['id' => $legacy, 'revision' => 2]);
        } finally {
            unlink($manifest);
        }
    }

    public function test_backfill_quarantines_a_foreign_group_without_losing_its_original_values(): void
    {
        $otherTenantId = $this->tenantId + 1;
        DB::table('tenants')->insert([
            'id' => $otherTenantId, 'code' => 'TEN-OTHER-PL', 'type' => 1, 'is_active' => 1,
            'email' => 'other-pl@test.local', 'phone' => '+10000000840',
        ]);
        $foreignGroup = DB::table('user_groups')->insertGetId(['tenant_id' => $otherTenantId, 'name' => 'Foreign group']);
        $legacy = $this->insertList(null, '5.00');
        DB::table('price_lists')->where('id', $legacy)->update(['user_group_id' => $foreignGroup]);

        $migration = require module_path('PriceList', 'Database/migrations/2026_11_19_170200_add_audience_priority_and_revision_to_price_lists_table.php');
        $migration->up();

        $this->assertDatabaseHas('price_lists', [
            'id' => $legacy, 'is_active' => 0, 'audience_type' => null, 'user_group_id' => null,
            'legacy_user_group_id' => $foreignGroup, 'legacy_is_active' => 1,
        ]);
        $this->assertNull($this->resolve(null, 10));
    }

    public function test_cross_tenant_list_never_resolves(): void
    {
        // REQ-074 (Principle I): a list on a different tenant is invisible.
        $this->assertNull($this->app->make(PriceListResolverInterface::class)->resolve(
            variantId: $this->variantId,
            tenantId: 99999,
            currency: 'USD',
            userId: $this->memberUserId,
            quantity: 10,
            evaluatedAt: now(),
        ));
    }

    public function test_drafts_and_future_versions_keep_the_current_price_until_activation(): void
    {
        DB::table('price_lists')->where('id', $this->listId)->update(['is_active' => 0]);
        $now = CarbonImmutable::now('UTC');
        $activation = $now->addHour();
        $this->insertVersion($now->subHour(), [[10, '8.00']]);
        $this->insertVersion(null, [[1, '1.00']]);
        $this->insertVersion($activation, [[1, '9.00'], [6, '7.00'], [10, '6.00']]);

        $this->assertSame('8.00', $this->resolve($this->memberUserId, 10, at: $activation->subSecond()));
        $this->assertSame('9.00', $this->resolve($this->memberUserId, 5, at: $activation));
        $this->assertSame('7.00', $this->resolve($this->memberUserId, 6, at: $activation));
        $this->assertSame('6.00', $this->resolve($this->memberUserId, 10, at: $activation));
        $resolver = $this->app->make(PriceListResolverInterface::class);
        $this->assertSame([6, 10], $resolver->futureQuantities($this->variantId, $this->tenantId, 'USD', $this->memberUserId, 1, $activation));
        $this->assertSame([], $resolver->futureQuantities($this->variantId, $this->tenantId, 'USD', null, 1, $activation));
    }

    public function test_an_expired_replacement_does_not_revive_the_old_version(): void
    {
        $now = CarbonImmutable::now('UTC');
        $this->insertVersion($now->subWeek(), [[1, '8.00']]);
        $this->insertVersion($now->subHour(), [[1, '5.00']], [
            'valid_to' => $now->subDay()->toDateString(),
        ]);

        $this->assertNull($this->resolve($this->memberUserId, 10, at: $now));
    }

    public function test_company_location_and_channel_have_specificity_without_changing_assortment(): void
    {
        $tenantId = $this->tenantId;
        $company = DB::table('pricing_companies')->insertGetId(['tenant_id' => $tenantId, 'name' => 'Trade']);
        $location = DB::table('pricing_company_locations')->insertGetId(['tenant_id' => $tenantId, 'company_id' => $company, 'name' => 'East']);
        $channel = DB::table('pricing_storefront_channels')->insertGetId(['tenant_id' => $tenantId, 'name' => 'Trade website', 'host' => 'trade.example.test']);
        DB::table('pricing_company_memberships')->insert(['tenant_id' => $tenantId, 'user_id' => $this->memberUserId, 'location_id' => $location]);
        $at = CarbonImmutable::now('UTC')->subHour();
        $this->insertVersion($at, [[1, '10.00']]);
        $companyList = $this->insertList(PriceListAudience::TENANT_WIDE, priority: 100);
        $locationList = $this->insertList(PriceListAudience::TENANT_WIDE, priority: 90);
        $channelList = $this->insertList(PriceListAudience::TENANT_WIDE);
        $scope = ['audience_type' => PriceListAudience::TENANT_WIDE->value, 'user_group_id' => null, 'company_id' => $company];
        $this->insertVersion($at, [[1, '9.00']], [...$scope, 'price_list_id' => $companyList, 'priority' => 100]);
        $this->insertVersion($at, [[1, '8.00']], [...$scope, 'price_list_id' => $locationList, 'location_id' => $location, 'priority' => 90]);
        $this->insertVersion($at, [[1, '7.00']], [...$scope, 'price_list_id' => $channelList, 'location_id' => $location, 'channel_id' => $channel]);

        $catalog = app(ContractCatalogInterface::class);
        $buyer = $catalog->buyer($tenantId, $this->memberUserId, $channel);
        $resolver = app(PriceListResolverInterface::class);
        $this->assertSame('7.00', $resolver->resolve($this->variantId, $tenantId, 'USD', $this->memberUserId, 1, now(), $buyer)?->price);
        $this->assertSame('8.00', $this->resolve($this->memberUserId, 1));
        $this->assertNull($this->resolve(null, 1));

        $this->assertTrue($catalog->canSee($tenantId, $this->variantId, $catalog->buyer($tenantId, null)));
        DB::table('pricing_product_access')->insert(['tenant_id' => $tenantId, 'product_id' => $this->variantId, 'location_id' => $location, 'channel_id' => $channel]);
        $this->assertFalse($catalog->canSee($tenantId, $this->variantId, $catalog->buyer($tenantId, $this->memberUserId)));
        $this->assertTrue($catalog->canSee($tenantId, $this->variantId, $buyer));
    }

    public function test_staff_preview_compares_live_with_draft_percentage_and_fixed_tiers(): void
    {
        $this->insertVersion(CarbonImmutable::now('UTC')->subHour(), [[10, '8.00']]);
        $draft = $this->insertVersion(null, [[1, null], [6, '8.00']], ['percentage_adjustment' => '-25.0000']);

        $input = [
            'customer_id' => $this->memberUserId, 'variant_id' => $this->variantId,
            'currency_id' => $this->currencyId, 'version_id' => $draft,
        ];
        config(['cart.default_currency' => 'USD']);

        [$one, $six] = Tenant::findOrFail($this->tenantId)->run(fn () => [
            app(StaffPriceListPreviewInterface::class)->preview($this->tenantId, $this->listId, [...$input, 'quantity' => 1]),
            app(StaffPriceListPreviewInterface::class)->preview($this->tenantId, $this->listId, [...$input, 'quantity' => 6]),
        ]);

        $this->assertSame('12.00', $one['live_unit_amount']);
        $this->assertSame('9.00', $one['preview_unit_amount']);
        $this->assertSame('applied', $one['reason']);
        $this->assertSame(1, $one['matched_min_quantity']);
        $this->assertSame('8.00', $six['preview_unit_amount']);
        $this->assertSame(6, $six['matched_min_quantity']);
    }

    private function insertVersion(?CarbonImmutable $activation, array $tiers, array $overrides = []): int
    {
        $id = DB::table('price_list_versions')->insertGetId([
            'tenant_id' => $this->tenantId, 'price_list_id' => $this->listId, 'revision' => 1,
            'user_group_id' => $this->groupId, 'audience_type' => PriceListAudience::CUSTOMER_GROUP->value,
            'name' => 'Test version', 'currency_id' => $this->currencyId, 'is_active' => 1,
            'activates_at' => $activation?->format('Y-m-d H:i:s.u'),
            'published_at' => $activation?->subDay()->format('Y-m-d H:i:s.u'),
            ...$overrides,
        ]);
        DB::table('price_list_version_items')->insert(array_map(fn (array $tier): array => [
            'price_list_version_id' => $id, 'variant_id' => $this->variantId,
            'min_quantity' => $tier[0], 'price' => $tier[1],
        ], $tiers));

        return $id;
    }

    private function insertList(?PriceListAudience $audience, ?string $price = null, int $minQuantity = 1, int $priority = 0): int
    {
        $id = DB::table('price_lists')->insertGetId([
            'tenant_id' => $this->tenantId,
            'user_group_id' => $audience === PriceListAudience::CUSTOMER_GROUP ? $this->groupId : null,
            'audience_type' => $audience?->value,
            'priority' => $priority,
            'name' => 'Price List',
            'currency_id' => $this->currencyId,
            'is_active' => 1,
        ]);

        if ($price !== null) {
            DB::table('price_list_items')->insert([
                'price_list_id' => $id, 'variant_id' => $this->variantId, 'price' => $price, 'min_quantity' => $minQuantity,
            ]);
        }

        return $id;
    }
}
