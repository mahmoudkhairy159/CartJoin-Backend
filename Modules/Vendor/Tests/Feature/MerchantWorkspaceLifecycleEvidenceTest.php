<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\Vendor\App\Contracts\MerchantWorkspaceLifecycleReadInterface;
use Modules\Vendor\App\Contracts\TenantVendorServiceInterface;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

final class MerchantWorkspaceLifecycleEvidenceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_actual_join_and_reapproval_keep_original_workspace_inception_after_many_transitions(): void
    {
        $time = CarbonImmutable::parse('2026-11-20T09:00:00.900000Z');
        CarbonImmutable::setTestNow($time);
        Carbon::setTestNow($time);
        $tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        TenantSetting::query()->where('tenant_id', $tenant->id)->firstOrFail()->update(['vendor_marketplace_enabled' => 1]);
        $vendor = $this->vendorWithOwner();
        $service = app(TenantVendorServiceInterface::class);
        $link = $service->createOne(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id]);
        $service->approve($link->id);
        $first = DB::table('vendor_merchant_events')->where('kind', 2)->first();
        for ($i = 0; $i < 105; $i++) {
            $service->suspend($link->id);
            $service->approve($link->id);
        }
        $read = app(MerchantWorkspaceLifecycleReadInterface::class);
        $batch = $read->approvalsBatch($tenant->id, $vendor->id, $time->startOfMonth(), $time->addMonth()->startOfMonth(), $time->addDay());
        $this->assertCount(1, $batch->items);
        $this->assertSame((int) $first->id, $batch->items[0]['id']);
        $this->assertTrue($batch->items[0]['baseline_proven']);
        $this->assertSame('approved', $batch->items[0]['state_as_of']);
        $this->assertSame('2026-11-20T09:00:00.900000+00:00', $batch->items[0]['occurred_at']);
        $this->assertFalse($batch->has_more);
    }

    public function test_parent_rollback_removes_workspace_join_and_approval_receipts(): void
    {
        $tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        TenantSetting::query()->where('tenant_id', $tenant->id)->firstOrFail()->update(['vendor_marketplace_enabled' => 1]);
        $vendor = $this->vendorWithOwner();
        DB::beginTransaction();
        try {
            $service = app(TenantVendorServiceInterface::class);
            $link = $service->createOne(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id]);
            $service->approve($link->id);
            $this->assertGreaterThan(0, DB::table('vendor_merchant_events')->count());
        } finally {
            DB::rollBack();
        }
        $this->assertSame(0, DB::table('vendor_merchant_events')->count());
    }

    public function test_legacy_reapproval_is_not_assigned_a_new_inception_month(): void
    {
        $time = CarbonImmutable::parse('2026-11-20T09:00:00.900000Z');
        CarbonImmutable::setTestNow($time);
        Carbon::setTestNow($time);
        $tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        TenantSetting::query()->where('tenant_id', $tenant->id)->firstOrFail()->update(['vendor_marketplace_enabled' => 1]);
        $vendor = $this->vendorWithOwner();
        $link = TenantVendor::create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2,
            'first_approved_at' => '2026-10-01 09:00:00']);
        $migration = require base_path('Modules/Vendor/Database/migrations/2026_11_19_090100_create_vendor_merchant_lifecycle_evidence.php');
        $migration->down();
        $migration->up();
        $service = app(TenantVendorServiceInterface::class);
        $service->suspend($link->id);
        $service->approve($link->id);
        $read = app(MerchantWorkspaceLifecycleReadInterface::class);
        $batch = $read->approvalsBatch($tenant->id, $vendor->id, $time->startOfMonth(), $time->addMonth()->startOfMonth(), $time->addDay());
        $this->assertSame([], $batch->items);
        $this->assertSame(1, $batch->coverage['unknown_baseline']);
        $this->assertFalse($batch->coverage['complete']);
        $observed = $read->forWorkspaces($tenant->id, [$vendor->id], $time->addDay())[$vendor->id];
        $this->assertFalse($observed['baseline_proven']);
        $this->assertSame('approved', $observed['state_as_of']);
    }

    public function test_backdated_raw_approved_import_stays_unknown_even_after_later_genuine_reapproval(): void
    {
        $time = CarbonImmutable::parse('2026-11-20T09:00:00.900000Z');
        CarbonImmutable::setTestNow($time);
        Carbon::setTestNow($time);
        $tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        TenantSetting::query()->where('tenant_id', $tenant->id)->firstOrFail()->update(['vendor_marketplace_enabled' => 1]);
        $vendor = $this->vendorWithOwner();
        $link = TenantVendor::create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2,
            'first_approved_at' => '2026-10-01 09:00:00']);
        $service = app(TenantVendorServiceInterface::class);
        $service->suspend($link->id);
        $service->approve($link->id);
        $batch = app(MerchantWorkspaceLifecycleReadInterface::class)->approvalsBatch($tenant->id, $vendor->id,
            $time->startOfMonth(), $time->addMonth()->startOfMonth(), $time->addDay());
        $this->assertSame([], $batch->items);
        $this->assertSame(1, $batch->coverage['unknown_baseline']);
        $this->assertFalse($batch->coverage['complete']);
    }

    private function vendorWithOwner(): Vendor
    {
        $vendor = Vendor::factory()->create();
        VendorAdmin::factory()->forVendor($vendor->id)->owner()->create();

        return $vendor;
    }
}
