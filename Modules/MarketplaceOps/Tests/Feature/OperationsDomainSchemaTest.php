<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\MarketplaceOps\App\DTOs\OperationsContext;
use Modules\MarketplaceOps\App\Enums\OperationsActorType;
use Modules\MarketplaceOps\App\Enums\ServiceCaseStatus;
use Modules\MarketplaceOps\App\Models\ServiceCase;
use Modules\MarketplaceOps\App\Models\ServiceCaseEvent;
use Modules\MarketplaceOps\App\Models\ServicePolicy;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class OperationsDomainSchemaTest extends TestCase
{
    use RefreshDatabase {
        beginDatabaseTransaction as private beginOriginalDatabaseTransaction;
    }

    private object $migration;

    private Tenant $tenant;

    private Vendor $vendor;

    public function beginDatabaseTransaction(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->exec('PRAGMA foreign_keys = ON');
        $this->beginOriginalDatabaseTransaction();
        // The suite shares its in-memory PDO. Restore its configured setting
        // after rollback, even after Laravel disconnects this connection.
        $this->beforeApplicationDestroyed(fn () => $pdo->exec('PRAGMA foreign_keys = OFF'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->migration = require base_path('Modules/MarketplaceOps/Database/migrations/2026_11_18_070000_create_marketplace_operations_tables.php');
        if (! Schema::hasTable('marketplace_service_policies')) {
            $this->migration->up();
        }
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::create(['slug' => 'ops-vendor', 'email' => 'ops@example.test', 'phone' => '+2000000031', 'is_active' => 1]);
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        $this->migration->down();
        parent::tearDown();
    }

    private function serviceCase(int $tenantId): ServiceCase
    {
        return ServiceCase::create(['tenant_id' => $tenantId, 'vendor_id' => $this->vendor->id, 'title' => 'Synthetic review concern', 'opening_message' => 'Review the safe reference before deciding.', 'idempotency_key' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64)]);
    }

    private function event(ServiceCase $case, ?int $tenantId = null): ServiceCaseEvent
    {
        return ServiceCaseEvent::create(['tenant_id' => $tenantId ?? $case->tenant_id, 'vendor_id' => $case->vendor_id, 'case_id' => $case->id, 'event_kind' => 1, 'actor_type' => 2, 'actor_id' => 1, 'to_status' => 1, 'result_revision' => 1, 'idempotency_key' => (string) Str::uuid(), 'payload_hash' => str_repeat('b', 64), 'note' => 'Synthetic reviewer note.', 'occurred_at' => now()]);
    }

    public function test_policy_translations_and_clock_are_immutable_after_publication(): void
    {
        $policy = ServicePolicy::create(['tenant_id' => $this->tenant->id, 'version' => 1, 'idempotency_key' => (string) Str::uuid(), 'payload_hash' => str_repeat('a', 64), 'policy_hash' => str_repeat('b', 64), 'dispatch_hours' => null, 'required_document_types' => [1], 'required_expiry_types' => [1], 'published_at' => now(), 'en' => ['title' => 'Synthetic service policy', 'body' => 'A local test policy without an automatic dispatch target.'], 'ar' => ['title' => 'سياسة خدمة تجريبية', 'body' => 'سياسة اختبار محلية دون هدف إرسال تلقائي.']]);
        self::assertSame('Synthetic service policy', $policy->translate('en')->title);
        self::assertSame('سياسة خدمة تجريبية', $policy->translate('ar')->title);
        self::assertNull($policy->dispatch_hours);

        try {
            $policy->update(['dispatch_hours' => 48]);
            self::fail('Published clocks must not change.');
        } catch (\LogicException) {
            self::assertNull($policy->fresh()->dispatch_hours);
        }
        $this->expectException(\LogicException::class);
        $policy->translate('en')->update(['body' => 'Rewritten terms']);
    }

    public function test_case_defaults_and_tenant_scope_do_not_expose_another_store(): void
    {
        $own = $this->serviceCase((int) $this->tenant->id);
        $other = Tenant::factory()->create();
        $foreign = $this->serviceCase((int) $other->id);
        self::assertSame(ServiceCaseStatus::OPEN, $own->status);
        self::assertSame(1, $own->revision);
        self::assertSame([$own->id], ServiceCase::query()->pluck('id')->all());
        self::assertNull(ServiceCase::find($foreign->id));
        $this->expectException(\DomainException::class);
        $own->update(['tenant_id' => $other->id]);
    }

    public function test_case_conversation_cannot_be_rewritten(): void
    {
        $event = $this->event($this->serviceCase((int) $this->tenant->id));
        $this->expectException(\LogicException::class);
        $event->update(['note' => 'Erase prior evidence']);
    }

    public function test_database_rejects_a_conversation_row_from_another_store(): void
    {
        self::assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        $case = $this->serviceCase((int) $this->tenant->id);
        $other = Tenant::factory()->create();
        $this->expectException(QueryException::class);
        $this->event($case, (int) $other->id);
    }

    public function test_platform_read_scope_cannot_become_a_vendor_or_body_selected_scope(): void
    {
        $platform = new OperationsContext(OperationsActorType::PLATFORM, 1, null);
        self::assertNull($platform->tenantId);
        foreach ([[OperationsActorType::VENDOR, 1, null, 1], [OperationsActorType::TENANT, 1, 1, 1], [OperationsActorType::PLATFORM, 1, -1, null], [OperationsActorType::UNKNOWN, 1, 1, null]] as $args) {
            try {
                new OperationsContext(...$args);
                self::fail('Invalid authenticated scope must be rejected.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_new_schema_reverses_without_removing_producer_records(): void
    {
        $this->serviceCase((int) $this->tenant->id);
        $this->migration->down();
        self::assertFalse(Schema::hasTable('marketplace_service_cases'));
        self::assertFalse(Schema::hasTable('marketplace_service_policies'));
        self::assertDatabaseHas('vendors', ['id' => $this->vendor->id]);
        self::assertDatabaseHas('tenants', ['id' => $this->tenant->id]);
    }
}
