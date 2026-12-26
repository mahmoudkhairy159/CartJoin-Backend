<?php

declare(strict_types=1);

namespace Modules\Tenant\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Tenant\App\Contracts\MerchantLifecycleReadInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\Vendor\App\Contracts\MerchantWorkspaceLifecycleReadInterface;
use Modules\Vendor\App\Contracts\TenantVendorServiceInterface;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

final class MerchantLifecycleDeletionEvidenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The normal suite disables FK enforcement. This isolated in-memory
        // class proves actual cascades without unrelated legacy rollback DDL.
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->artisan('migrate:fresh')->assertExitCode(0);
    }

    protected function tearDown(): void
    {
        DB::statement('PRAGMA foreign_keys = OFF');
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function clock(string $value): void
    {
        $time = CarbonImmutable::parse($value);
        CarbonImmutable::setTestNow($time);
        Carbon::setTestNow($time);
    }

    private function fixture(): array
    {
        $this->clock('2026-11-20T09:00:00.900000Z');
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        app(TenantContextInterface::class)->initialize($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        TenantSetting::query()->where('tenant_id', $tenant->id)->firstOrFail()->update(['vendor_marketplace_enabled' => 1]);
        $vendor = Vendor::factory()->create();
        VendorAdmin::factory()->forVendor($vendor->id)->owner()->create();
        $links = app(TenantVendorServiceInterface::class);
        $link = $links->createOne(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id]);
        $links->approve($link->id);

        return [$tenant, $vendor];
    }

    public function test_actual_tenant_cascade_retains_original_global_baselines_without_claiming_earlier_deletion(): void
    {
        [$tenant, $vendor] = $this->fixture();
        $asOf = CarbonImmutable::parse('2026-11-21');
        $businessRead = app(MerchantLifecycleReadInterface::class);
        $workspaceRead = app(MerchantWorkspaceLifecycleReadInterface::class);
        $original = $businessRead->forTenants([$tenant->id], $asOf)[$tenant->id];
        $originalWorkspace = $workspaceRead->forWorkspaces($tenant->id, [$vendor->id], $asOf)[$vendor->id];
        $this->clock('2026-11-22T10:00:00.100000Z');
        DB::statement('PRAGMA foreign_keys = ON');
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        DB::transaction(fn () => $tenant->delete());
        $this->assertFalse(DB::table('tenant_merchant_events')->where('tenant_id', $tenant->id)->exists());
        $this->assertFalse(DB::table('vendor_merchant_events')->where('tenant_id', $tenant->id)->exists());
        app(TenantContextInterface::class)->end();
        $batch = $businessRead->inceptionsBatch(null, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-12-01'), $asOf);
        $this->assertCount(1, $batch->items);
        $row = $batch->items[0];
        $this->assertSame($original['id'], $row['id']);
        $this->assertSame($original['occurred_at'], $row['occurred_at']);
        $this->assertSame($original['recorded_at'], $row['recorded_at']);
        $this->assertTrue($row['baseline_proven']);
        $this->assertTrue($row['scope_unavailable']);
        $this->assertFalse($row['coverage']['complete']);
        $this->assertNull($row['state_as_of']['active']);
        $this->assertArrayNotHasKey('deletion_observed_at', $row);
        $workspaceBatch = $workspaceRead->approvalsBatch(null, null, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-12-01'), $asOf);
        $this->assertCount(1, $workspaceBatch->items);
        $this->assertSame($originalWorkspace['id'], $workspaceBatch->items[0]['id']);
        $this->assertTrue($workspaceBatch->items[0]['scope_unavailable']);
        $this->assertSame('unknown', $workspaceBatch->items[0]['state_as_of']);
        $this->assertFalse($workspaceBatch->coverage['complete']);
    }

    public function test_restricted_customer_group_reference_preserves_whole_tenant_deletion(): void
    {
        [$tenant] = $this->fixture();
        $currencyId = DB::table('currencies')->insertGetId(['code' => 'PLX', 'symbol' => '$', 'exchange_rate' => 1]);
        $groupId = DB::table('user_groups')->insertGetId(['tenant_id' => $tenant->id, 'name' => 'Wholesale']);
        $listId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenant->id, 'user_group_id' => $groupId, 'currency_id' => $currencyId,
            'name' => 'Wholesale list', 'audience_type' => PriceListAudience::CUSTOMER_GROUP->value,
        ]);

        DB::statement('PRAGMA foreign_keys = ON');

        try {
            DB::table('user_groups')->where('id', $groupId)->delete();
            $this->fail('The group foreign key must restrict a direct delete.');
        } catch (QueryException $e) {
            $this->assertSame('23000', (string) $e->getCode());
        }

        $this->assertTrue($tenant->delete());
        $this->assertDatabaseMissing('price_lists', ['id' => $listId]);
        $this->assertDatabaseMissing('user_groups', ['id' => $groupId]);
    }

    public function test_live_and_deleted_inceptions_share_one_original_cursor_without_duplicates(): void
    {
        [$deleted] = $this->fixture();
        app(TenantContextInterface::class)->end();
        $live = Tenant::factory()->create(['is_active' => 1]);
        DB::statement('PRAGMA foreign_keys = ON');
        DB::transaction(fn () => $deleted->delete());
        $reader = app(MerchantLifecycleReadInterface::class);
        $from = CarbonImmutable::parse('2026-11-01');
        $to = CarbonImmutable::parse('2026-12-01');
        $cutoff = CarbonImmutable::parse('2026-11-21');
        $first = $reader->inceptionsBatch(null, $from, $to, $cutoff, 0, 1);
        $second = $reader->inceptionsBatch(null, $from, $to, $cutoff, $first->next_cursor, 1);
        $this->assertTrue($first->has_more);
        $this->assertFalse($second->has_more);
        $this->assertSame([$deleted->id, $live->id], [$first->items[0]['tenant_id'], $second->items[0]['tenant_id']]);
        $this->assertTrue($first->items[0]['scope_unavailable']);
        $this->assertGreaterThan($first->next_cursor, $second->next_cursor);
        $this->assertSame([], $second->coverage);
    }

    public function test_rollback_of_hard_deletion_restores_private_ledgers_and_removes_retention_markers(): void
    {
        [$tenant] = $this->fixture();
        $beforeTenant = DB::table('tenant_merchant_events')->count();
        $beforeWorkspace = DB::table('vendor_merchant_events')->count();
        DB::statement('PRAGMA foreign_keys = ON');
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        DB::beginTransaction();
        $tenant->delete();
        $this->assertSame(1, DB::table('deleted_tenant_merchant_inceptions')->count());
        $this->assertSame(1, DB::table('deleted_vendor_merchant_inceptions')->count());
        DB::rollBack();
        $this->assertSame(0, DB::table('deleted_tenant_merchant_inceptions')->count());
        $this->assertSame(0, DB::table('deleted_vendor_merchant_inceptions')->count());
        $this->assertSame($beforeTenant, DB::table('tenant_merchant_events')->count());
        $this->assertSame($beforeWorkspace, DB::table('vendor_merchant_events')->count());
    }

    public function test_actual_fk_rejected_delete_publishes_no_marker_and_preserves_financial_rows_even_without_outer_transaction(): void
    {
        [$tenant] = $this->fixture();
        $billing = app(SubscriptionServiceInterface::class);
        $plan = $billing->createPlan(['slug' => 'protected-financial-source', 'version' => 1, 'billing_cycle' => 1,
            'currency_code' => 'EGP', 'price' => '100.00', 'trial_days' => 14, 'grace_days' => 7,
            'max_products' => 100, 'max_vendors' => 10, 'max_staff' => 10, 'marketplace_enabled' => 1,
            'is_published' => 1, 'is_active' => 1, 'is_test' => 1, 'en' => ['name' => 'Protected package'], 'ar' => ['name' => 'باقة محمية']]);
        $billing->enroll($tenant->id, $plan->id);
        $quote = $billing->quote($tenant->id, $plan->id);
        $billing->requestChange($tenant->id, $quote['quote_id'], (string) Str::uuid());
        $this->assertSame(1, DB::table('subscription_invoices')->count());
        // An independent FK produces a real SQL rejection. Tenant-wide
        // financial cascades alone are not a universal deletion restriction.
        Schema::create('merchant_lifecycle_delete_blockers', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
        });
        DB::table('merchant_lifecycle_delete_blockers')->insert(['tenant_id' => $tenant->id]);
        DB::statement('PRAGMA foreign_keys = ON');
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        try {
            $tenant->delete();
            $this->fail('The independent FK restriction must remain effective.');
        } catch (QueryException $error) {
            $this->assertStringContainsString('FOREIGN KEY', $error->getMessage());
        }
        $this->assertTrue(DB::table('tenants')->where('id', $tenant->id)->exists());
        $this->assertSame(1, DB::table('subscription_invoices')->count());
        $this->assertTrue(DB::table('tenant_merchant_events')->where('tenant_id', $tenant->id)->exists());
        $this->assertSame(0, DB::table('deleted_tenant_merchant_inceptions')->count());
        $this->assertSame(0, DB::table('deleted_vendor_merchant_inceptions')->count());
        $row = app(MerchantLifecycleReadInterface::class)->forTenants([$tenant->id], CarbonImmutable::parse('2026-11-21'))[$tenant->id];
        $this->assertArrayNotHasKey('scope_unavailable', $row);
        $this->assertTrue($row['coverage']['complete']);
    }
}
