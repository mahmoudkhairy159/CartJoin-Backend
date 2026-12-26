<?php

declare(strict_types=1);

namespace Modules\PriceList\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Cart\Tests\Concerns\CreatesActiveVariant;
use Modules\Currency\App\Models\Currency;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\PriceList\App\Enums\PriceListCsvKind;
use Modules\PriceList\App\Enums\PriceListCsvStatus;
use Modules\PriceList\App\Models\PriceList;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

final class PriceListVersionTest extends TestCase
{
    use CreatesActiveVariant;
    use RefreshDatabase {
        beginDatabaseTransaction as private beginPriceListTestTransaction;
    }

    private const ROUTE = '/api/tenant/v1/price-lists';

    public function beginDatabaseTransaction()
    {
        if ($this->name() !== 'test_tenant_deletion_cascades_versions_and_csv_runs_before_removing_groups'
            || DB::connection()->getDriverName() !== 'sqlite') {
            $this->beginPriceListTestTransaction();

            return;
        }

        // SQLite ignores PRAGMA changes inside transactions. Restore the
        // setting on the same PDO shared by subsequent in-memory tests.
        $pdo = DB::connection()->getPdo();
        $foreignKeys = (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn();
        $pdo->exec('PRAGMA foreign_keys = ON');
        $this->beginPriceListTestTransaction();
        $this->beforeApplicationDestroyed(fn () => $pdo->exec('PRAGMA foreign_keys = '.$foreignKeys));
    }

    public function test_scoped_version_draft_and_agreement_queries_validate_without_disclosing_other_stores(): void
    {
        $tenant = Tenant::factory()->create();
        $this->staff($tenant);
        $draft = $this->newDraft();
        $path = self::ROUTE.'/'.$draft['price_list_id'];
        $invalid = [
            '/versions?per_page=0' => 'per_page',
            '/versions/options?search[]=123' => 'search',
            '/versions/options?search='.str_repeat('1', 501) => 'search',
            '/draft/items?page[]=2' => 'page',
            '/vendor-agreements?per_page=1.5' => 'per_page',
        ];
        foreach ($invalid as $suffix => $key) {
            $this->getJson($path.$suffix)->assertUnprocessable()->assertJsonValidationErrors($key)
                ->assertJsonPath('success', false)->assertJsonPath('statusCode', 422);
        }
        $this->getJson($path.'/versions/options?search=%20%23'.$draft['id'].'%20&perPage=3')
            ->assertOk()->assertJsonPath('data.data.0.id', $draft['id'])->assertJsonPath('data.pagination.per_page', 3);
        $this->getJson($path.'/versions?perPage=123')->assertOk()->assertJsonPath('data.pagination.per_page', 100);
        $this->getJson($path.'/draft/items')->assertOk()->assertJsonPath('data.page.pagination.per_page', 25);
        $this->getJson($path.'/vendor-agreements')->assertOk()->assertJsonPath('data.pagination.per_page', 25);

        $this->staff(Tenant::factory()->create());
        foreach (array_keys($invalid) as $suffix) {
            $this->getJson($path.$suffix)->assertNotFound();
        }
    }

    public function test_vendor_agreement_read_validates_pagination_in_the_authenticated_workspace(): void
    {
        config(['tenancy.enabled' => true]);
        $tenant = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        DB::table('tenant_vendors')->insert(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2]);
        $this->actingAs(VendorAdmin::factory()->forVendor((int) $vendor->id)->create(), 'vendor-api');
        $path = '/api/vendor/v1/price-list-agreements';
        $headers = ['X-Tenant-ID' => (string) $tenant->id];
        $this->getJson($path.'?per_page[]=5&page=bad', $headers)->assertUnprocessable()
            ->assertJsonPath('statusCode', 422)->assertJsonPath('success', false)->assertJsonValidationErrors(['per_page', 'page']);
        $this->getJson($path.'?perPage=7', $headers)->assertOk()->assertJsonPath('data.pagination.per_page', 7);
    }

    public function test_only_the_sku_vendor_can_approve_and_edited_terms_require_a_new_approval(): void
    {
        $tenant = Tenant::factory()->create();
        config(['pricelist.contract_tenants' => (string) $tenant->id, 'tenancy.enabled' => true]);
        $this->staff($tenant);
        $tenantAdmin = auth('tenant-api')->user();
        $seller = Vendor::factory()->create();
        $otherSeller = Vendor::factory()->create();
        foreach ([$seller, $otherSeller] as $vendor) {
            DB::table('tenant_vendors')->insert(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2]);
        }
        $variant = $this->createActiveVariant((int) $tenant->id);
        DB::table('products')->where('id', $variant->product_id)->update(['vendor_id' => $seller->id]);
        $draft = $this->newDraft();
        $path = self::ROUTE.'/'.$draft['price_list_id'];
        $tier = ['variant_id' => $variant->id, 'min_quantity' => 1, 'price' => '15.00'];
        $revision = $this->postJson($path.'/draft/items', ['expected_revision' => $draft['revision'], 'items' => [$tier]])
            ->assertOk()->json('data.revision');
        $this->postJson($path.'/draft/publish', ['expected_revision' => $revision])->assertUnprocessable();
        $proposal = $this->postJson($path.'/vendor-agreements', [
            'expected_revision' => $revision, 'variant_id' => $variant->id, 'unit_floor' => '13.00',
            'allow_stacking' => true, 'funding_owner' => 2, 'tenant_funding_per_unit' => '1.75',
        ])->assertCreated()->json('data.id');
        $approval = '/api/vendor/v1/price-list-agreements/'.$proposal.'/approve';
        $workspace = ['X-Tenant-ID' => (string) $tenant->id];
        $this->actingAs(VendorAdmin::factory()->forVendor((int) $otherSeller->id)->create(), 'vendor-api')
            ->postJson($approval, [], $workspace)->assertNotFound();
        $sellerAdmin = VendorAdmin::factory()->forVendor((int) $seller->id)->create();
        $this->actingAs($sellerAdmin, 'vendor-api')
            ->postJson($approval, [], $workspace)->assertOk()->assertJsonPath('data.state', 2);

        $this->actingAs($tenantAdmin, 'tenant-api');
        $revision = $this->postJson($path.'/draft/items', ['expected_revision' => $revision, 'items' => [[...$tier, 'price' => '14.00']]])
            ->assertOk()->json('data.revision');
        $this->postJson($path.'/draft/publish', ['expected_revision' => $revision])->assertUnprocessable();
        $newProposal = $this->postJson($path.'/vendor-agreements', [
            'expected_revision' => $revision, 'variant_id' => $variant->id, 'unit_floor' => '13.00',
            'allow_stacking' => true, 'funding_owner' => 2, 'tenant_funding_per_unit' => '1.75',
        ])->assertCreated()->json('data.id');
        $this->actingAs($sellerAdmin, 'vendor-api')
            ->postJson('/api/vendor/v1/price-list-agreements/'.$newProposal.'/approve', [], $workspace)->assertOk();
        $this->actingAs($tenantAdmin, 'tenant-api')
            ->postJson($path.'/draft/publish', ['expected_revision' => $revision])->assertOk();
        $snapshot = DB::table('price_list_version_items')->where('price_list_version_id', $draft['id'])
            ->where('variant_id', $variant->id)->value('vendor_agreement');
        $agreement = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($newProposal, $agreement['proposal_id']);
        $this->assertSame('1.75', $agreement['tenant_funding_per_unit']);
    }

    public function test_new_draft_tiers_are_private_until_utc_activation_and_v1_writes_are_rejected(): void
    {
        $tenant = Tenant::factory()->create();
        $this->staff($tenant);
        $variant = $this->createActiveVariant($tenant->id);
        $draft = $this->newDraft();
        $path = self::ROUTE.'/'.$draft['price_list_id'];
        $activation = now()->utc()->addDays(2)->startOfSecond();

        $this->getJson($path.'/versions')->assertOk()->assertJsonPath('data.active_version_id', null);
        $this->postJson($path.'/items', ['items' => [['variant_id' => $variant->id, 'price' => '15.00']]])->assertConflict();
        $this->postJson($path.'/draft/publish', ['expected_revision' => $draft['revision']])->assertUnprocessable()
            ->assertJsonValidationErrors('items');

        $rows = [['variant_id' => $variant->id, 'min_quantity' => 1, 'price' => '15.00'],
            ['variant_id' => $variant->id, 'min_quantity' => 10, 'price' => '12.00']];
        $revision = $this->postJson($path.'/draft/items', ['expected_revision' => $draft['revision'], 'items' => $rows])
            ->assertOk()->json('data.revision');
        $this->postJson($path.'/draft/items', ['expected_revision' => $draft['revision'], 'items' => $rows])
            ->assertConflict()->assertJsonPath('data.current_revision', $revision);
        $this->postJson($path.'/draft/items', ['expected_revision' => $revision, 'items' => [[...$rows[1], 'create_only' => true]]])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.min_quantity');
        $this->getJson($path.'/draft/items')->assertOk()->assertJsonPath('data.page.pagination.total', 2);
        $this->getJson($path.'/items')->assertOk()->assertJsonPath('data.pagination.total', 0);

        $published = $this->postJson($path.'/draft/publish', ['expected_revision' => $revision, 'activates_at' => $activation->toISOString()])
            ->assertOk()->assertJsonPath('data.effective_state', 'scheduled')->json('data');
        $this->getJson($path.'/versions')->assertOk()->assertJsonPath('data.draft', null)->assertJsonPath('data.active_version_id', null);
        $this->travelTo($activation);
        $this->getJson($path.'/versions')->assertOk()->assertJsonPath('data.active_version_id', $published['id']);
        $this->getJson($path.'/items')->assertOk()->assertJsonPath('data.pagination.total', 2);
    }

    public function test_legacy_baseline_survives_drafts_and_cancelling_a_scheduled_replacement(): void
    {
        $tenant = Tenant::factory()->create();
        $this->staff($tenant);
        $variant = $this->createActiveVariant($tenant->id);
        $list = PriceList::create([
            'tenant_id' => $tenant->id, 'name' => 'Current list', 'currency_id' => Currency::factory()->create()->id,
            'audience_type' => 1, 'is_active' => 1,
        ]);
        DB::table('price_list_items')->insert(['price_list_id' => $list->id, 'variant_id' => $variant->id, 'min_quantity' => 1, 'price' => '18.00']);
        $path = self::ROUTE.'/'.$list->id;
        $draft = $this->postJson($path.'/draft', ['expected_revision' => 1])->assertOk()->json('data');
        $baseline = $this->getJson($path.'/versions')->assertOk()->json('data.active_version_id');
        $this->assertNotNull($baseline);
        $revision = $this->postJson($path.'/draft/items', [
            'expected_revision' => $draft['revision'],
            'items' => [['variant_id' => $variant->id, 'min_quantity' => 1, 'price' => '14.00']],
        ])->assertOk()->json('data.revision');
        $this->getJson($path.'/items')->assertOk()->assertJsonPath('data.data.0.price', '18.00');

        $activation = now()->utc()->addDays(2)->startOfSecond();
        $scheduled = $this->postJson($path.'/draft/publish', ['expected_revision' => $revision, 'activates_at' => $activation->toISOString()])->assertOk()->json('data');
        $this->postJson($path.'/versions/'.$scheduled['id'].'/cancel', ['expected_revision' => $scheduled['revision']])
            ->assertOk()->assertJsonPath('data.effective_state', 'cancelled');
        $this->travelTo($activation);
        $this->getJson($path.'/versions')->assertOk()->assertJsonPath('data.active_version_id', $baseline);
        $this->getJson($path.'/items')->assertOk()->assertJsonPath('data.data.0.price', '18.00');

        $draft = $this->postJson($path.'/draft')->assertOk()->json('data');
        $revision = $this->postJson($path.'/draft/items', [
            'expected_revision' => $draft['revision'],
            'items' => [['variant_id' => $variant->id, 'min_quantity' => 1, 'price' => '16.00']],
        ])->assertOk()->json('data.revision');
        $replacement = $this->postJson($path.'/draft/publish', ['expected_revision' => $revision])->assertOk()->json('data');
        $this->getJson($path.'/items')->assertOk()->assertJsonPath('data.data.0.price', '16.00');

        $this->travelTo($activation->copy()->addSecond());
        $restored = $this->postJson($path.'/versions/'.$baseline.'/rollback', ['expected_revision' => $replacement['revision']])
            ->assertCreated()->json('data.id');
        $this->assertNotSame($baseline, $restored);
        $this->getJson($path.'/versions')->assertOk()->assertJsonPath('data.active_version_id', $restored);
        $this->getJson($path.'/items')->assertOk()->assertJsonPath('data.data.0.price', '18.00');

        $this->staff(Tenant::factory()->create());
        $this->getJson($path.'/versions')->assertNotFound();
    }

    public function test_bulk_backfill_is_dry_by_default_tenant_scoped_and_idempotent(): void
    {
        $tenant = Tenant::factory()->create();
        $foreignTenant = Tenant::factory()->create();
        $currency = Currency::factory()->create();
        $variant = $this->createActiveVariant((int) $tenant->id);
        $header = ['name' => 'Legacy list', 'currency_id' => $currency->id, 'audience_type' => 1];
        $list = PriceList::create([...$header, 'tenant_id' => $tenant->id, 'is_active' => 1]);
        PriceList::create([...$header, 'tenant_id' => $tenant->id, 'is_active' => 0]);
        $foreign = PriceList::create([...$header, 'tenant_id' => $foreignTenant->id, 'is_active' => 1]);
        DB::table('price_list_items')->insert(['price_list_id' => $list->id, 'variant_id' => $variant->id, 'min_quantity' => 5, 'price' => '13.00']);

        $args = ['tenant' => $tenant->id];
        $this->artisan('price-lists:backfill-versions', $args)
            ->expectsOutput('Price lists: 2. Quantity breaks: 1.')->assertSuccessful();
        $this->assertDatabaseCount('price_list_versions', 0);

        $this->artisan('price-lists:backfill-versions', [...$args, '--apply' => true])
            ->expectsOutput('Price lists: 2. Quantity breaks: 1.')->assertSuccessful();
        $versionId = DB::table('price_list_versions')->where('price_list_id', $list->id)->value('id');
        $this->assertNotNull($versionId);
        $this->assertDatabaseHas('price_list_version_items', ['price_list_version_id' => $versionId, 'variant_id' => $variant->id, 'min_quantity' => 5]);
        $this->assertDatabaseMissing('price_list_versions', ['price_list_id' => $foreign->id]);

        $this->artisan('price-lists:backfill-versions', [...$args, '--apply' => true])
            ->expectsOutput('Price lists: 0. Quantity breaks: 0.')->assertSuccessful();
        $this->assertDatabaseCount('price_list_versions', 2);
    }

    public function test_tenant_deletion_cascades_versions_and_csv_runs_before_removing_groups(): void
    {
        $tenant = Tenant::factory()->create();
        $currency = Currency::factory()->create();
        $staff = TenantAdmin::factory()->forTenant($tenant->id)->create();
        $groupId = DB::table('user_groups')->insertGetId(['tenant_id' => $tenant->id, 'name' => 'Historic buyers']);
        $header = ['tenant_id' => $tenant->id, 'name' => 'Wholesale', 'currency_id' => $currency->id];
        $listId = DB::table('price_lists')->insertGetId([...$header, 'audience_type' => PriceListAudience::TENANT_WIDE->value]);
        $versionId = DB::table('price_list_versions')->insertGetId([
            ...$header,
            'price_list_id' => $listId,
            'revision' => 2,
            'audience_type' => PriceListAudience::CUSTOMER_GROUP->value,
            'user_group_id' => $groupId,
        ]);
        $tierId = DB::table('price_list_version_items')->insertGetId([
            'price_list_version_id' => $versionId, 'variant_id' => 1, 'min_quantity' => 5, 'price' => '12.00',
        ]);
        $runId = (string) Str::uuid();
        DB::table('price_list_csv_runs')->insert([
            'id' => $runId, 'tenant_id' => $tenant->id, 'price_list_id' => $listId,
            'price_list_version_id' => $versionId, 'tenant_admin_id' => $staff->id,
            'kind' => PriceListCsvKind::IMPORT->value, 'status' => PriceListCsvStatus::QUEUED->value,
            'draft_revision' => 2, 'expires_at' => now()->addDay(),
        ]);

        try {
            DB::table('user_groups')->where('id', $groupId)->delete();
            $this->fail('A version must preserve its referenced group while the tenant exists.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', (string) $exception->getCode());
        }

        $this->assertTrue($tenant->delete());
        $this->assertDatabaseMissing('price_lists', ['id' => $listId]);
        $this->assertDatabaseMissing('price_list_versions', ['id' => $versionId]);
        $this->assertDatabaseMissing('price_list_version_items', ['id' => $tierId]);
        $this->assertDatabaseMissing('price_list_csv_runs', ['id' => $runId]);
        $this->assertDatabaseMissing('user_groups', ['id' => $groupId]);
    }

    private function newDraft(): array
    {
        return $this->postJson(self::ROUTE.'/drafts', [
            'name' => 'Studio wholesale', 'currency_id' => Currency::factory()->create(['is_active' => 1])->id,
            'audience_type' => 1,
        ])->assertCreated()->assertJsonPath('data.effective_state', 'draft')->json('data');
    }

    private function staff(Tenant $tenant): void
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 1]);
        $this->actingAs(TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]), 'tenant-api');
    }
}
