<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\MarketplaceOps\App\Contracts\OrderOperationsCommitmentReadInterface;
use Modules\MarketplaceOps\App\Models\OrderOperationsCommitment;
use Modules\MarketplaceOps\App\Models\PolicyAcceptance;
use Modules\MarketplaceOps\App\Models\ServicePolicy;
use Modules\MarketplaceOps\App\Services\ServiceTargetProjector;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

final class OrderOperationsCommitmentSourceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function clock(string $time): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($time));
        Carbon::setTestNow(CarbonImmutable::parse($time));
    }

    private function fixture(): array
    {
        Bus::fake();
        $this->clock('2026-11-20T09:00:00Z');
        // The migration uses the installation clock. This fixture needs the source
        // online before the order is confirmed, regardless of when PHPUnit runs.
        DB::table('order_operations_rollout')->where('id', 1)->update(['recorded_at' => now()->utc()->toDateTimeString()]);
        $tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        $vendor = Vendor::factory()->create();
        $staff = TenantAdmin::factory()->create(['tenant_id' => $tenant->id]);
        $seller = VendorAdmin::factory()->create(['vendor_id' => $vendor->id]);
        $policy = ServicePolicy::create(['tenant_id' => $tenant->id, 'version' => 1, 'idempotency_key' => (string) Str::uuid(),
            'payload_hash' => str_repeat('a', 64), 'policy_hash' => str_repeat('b', 64), 'dispatch_hours' => 24,
            'required_document_types' => [], 'required_expiry_types' => [], 'published_at' => now(), 'created_by' => $staff->id]);
        PolicyAcceptance::create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'policy_id' => $policy->id,
            'policy_hash' => $policy->policy_hash, 'accepted_by' => $seller->id, 'accepted_at' => now()]);
        $this->clock('2026-11-20T10:00:00Z');
        $order = Order::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id,
            'user_id' => User::factory()->create(['tenant_id' => null])->id]);
        app(OrderServiceInterface::class)->updateStatus($order, OrderStatus::CONFIRMED, $staff);

        return [$tenant, $vendor, $order];
    }

    public function test_original_accepted_clock_is_retained_independently_of_later_mutable_target_changes(): void
    {
        [$tenant, $vendor, $order] = $this->fixture();
        $target = app(ServiceTargetProjector::class)->project($tenant->id, $order->id);
        $this->assertNotNull($target);
        DB::table('marketplace_order_service_targets')->where('id', $target->id)->update(['dispatch_due_at' => '2099-01-01 00:00:00', 'policy_hash' => str_repeat('c', 64)]);
        $read = app(OrderOperationsCommitmentReadInterface::class);
        $batch = $read->dueBatch($tenant->id, $vendor->id, CarbonImmutable::parse('2026-11-21'), CarbonImmutable::parse('2026-11-22'), CarbonImmutable::parse('2026-11-22'));
        $this->assertCount(1, $batch->rows);
        $this->assertSame('2026-11-20T10:00:00+00:00', $batch->rows[0]['confirmed_at']);
        $this->assertSame('2026-11-21T10:00:00+00:00', $batch->rows[0]['due_at']);
        $this->assertSame(str_repeat('b', 64), $batch->rows[0]['policy_hash']);
        $this->assertSame('monitored', $batch->rows[0]['reason']);
        $this->assertTrue($batch->coverage['complete']);
        $this->assertSame([], $read->forOrders($tenant->id, [$order->id], CarbonImmutable::parse('2026-11-20T10:00:00Z')));
    }

    public function test_missing_projection_is_explicit_and_legacy_confirmation_is_not_fabricated(): void
    {
        [$tenant, $vendor, $order] = $this->fixture();
        $read = app(OrderOperationsCommitmentReadInterface::class);
        $batch = $read->dueBatch($tenant->id, $vendor->id, CarbonImmutable::parse('2026-11-21'), CarbonImmutable::parse('2026-11-22'), CarbonImmutable::parse('2026-11-22'));
        $this->assertFalse($batch->coverage['complete']);
        $this->assertSame(1, $batch->coverage['missing_projection']);
        $legacy = Order::factory()->confirmed()->create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id]);
        DB::table('order_status_history')->insert(['tenant_id' => $tenant->id, 'order_id' => $legacy->id, 'from_status' => 'pending', 'to_status' => 'confirmed', 'created_at' => '2026-11-20 10:00:00']);
        app(ServiceTargetProjector::class)->project($tenant->id, $legacy->id);
        $row = $read->forOrders($tenant->id, [$legacy->id], CarbonImmutable::parse('2026-11-22'))[$legacy->id];
        $this->assertSame('no_confirmation_evidence', $row['reason']);
        $this->assertNull($row['due_at']);
    }

    public function test_immutable_commitment_model_rejects_clock_rewrite(): void
    {
        [$tenant, , $order] = $this->fixture();
        app(ServiceTargetProjector::class)->project($tenant->id, $order->id);
        $this->expectException(\LogicException::class);
        OrderOperationsCommitment::query()->firstOrFail()->update(['due_at' => '2099-01-01 00:00:00']);
    }
}
