<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\MarketplaceOps\App\DTOs\OperationsContext;
use Modules\MarketplaceOps\App\Enums\OperationsActorType;
use Modules\MarketplaceOps\App\Enums\ServiceCaseStatus;
use Modules\MarketplaceOps\App\Exceptions\OperationsException;
use Modules\MarketplaceOps\App\Models\PolicyAcceptance;
use Modules\MarketplaceOps\App\Models\ServiceCase;
use Modules\MarketplaceOps\App\Models\ServiceCaseEvent;
use Modules\MarketplaceOps\App\Models\ServicePolicy;
use Modules\MarketplaceOps\App\Services\OperationsService;
use Modules\MarketplaceOps\App\Services\ServiceTargetProjector;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

final class OperationsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private OperationsService $service;

    private Tenant $tenant;

    private Vendor $vendor;

    private OperationsContext $staff;

    private OperationsContext $seller;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('marketplace_service_policies')) {
            (require base_path('Modules/MarketplaceOps/Database/migrations/2026_11_18_070000_create_marketplace_operations_tables.php'))->up();
        }
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::create(['slug' => 'workflow-seller', 'email' => 'seller@example.test', 'phone' => '+201200000001', 'is_active' => 1]);
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 1]);
        $staff = TenantAdmin::create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id, 'name' => 'Operations owner', 'username' => 'operations-owner', 'email' => 'owner@example.test', 'phone' => '+201100000001', 'password' => 'Secret-1!', 'is_owner' => 1, 'is_active' => 1]);
        $vendorRole = VendorRole::create(['vendor_id' => $this->vendor->id, 'permission_type' => VendorRole::PERMISSION_TYPE_ALL]);
        $seller = VendorAdmin::create(['vendor_id' => $this->vendor->id, 'role_id' => $vendorRole->id, 'name' => 'Vendor reviewer', 'email' => 'reviewer@example.test', 'phone' => '+201400000001', 'password' => 'Secret-1!', 'is_active' => 1]);
        TenantVendor::create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'status' => 2]);
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $this->staff = new OperationsContext(OperationsActorType::TENANT, (int) $staff->id, (int) $this->tenant->id);
        $this->seller = new OperationsContext(OperationsActorType::VENDOR, (int) $seller->id, (int) $this->tenant->id, (int) $this->vendor->id);
        $this->service = app(OperationsService::class);
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function policy(array $changes = []): array
    {
        return [...['idempotency_key' => (string) Str::uuid(), 'en' => ['title' => 'Synthetic operating rules', 'body' => 'Synthetic local operating rules, not a real commercial agreement.'], 'ar' => ['title' => 'قواعد تشغيل تجريبية', 'body' => 'قواعد تشغيل محلية للاختبار وليست اتفاقاً تجارياً حقيقياً.'], 'dispatch_hours' => null, 'required_document_types' => [1], 'required_expiry_types' => [1]], ...$changes];
    }

    private function confirmedOrder(string $time): Order
    {
        $order = Order::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id]);
        DB::table('order_status_history')->insert(['tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'from_status' => 'pending', 'to_status' => 'confirmed', 'created_at' => $time]);

        return $order;
    }

    public function test_dispatch_target_uses_policy_actually_accepted_before_confirmation(): void
    {
        $this->travelTo(Carbon::parse('2026-11-18 08:00:00', 'UTC'));
        $policy = $this->service->publishPolicy($this->staff, $this->policy(['dispatch_hours' => 24]));
        $this->service->acceptPolicy($this->seller, $policy->id, $policy->policy_hash);
        $this->travelTo(now()->addHour());
        $this->service->publishPolicy($this->staff, $this->policy(['dispatch_hours' => 1]));
        $order = $this->confirmedOrder('2026-11-18 10:00:00');
        $target = app(ServiceTargetProjector::class)->project($this->tenant->id, $order->id);
        self::assertSame($policy->id, $target->policy_id);
        self::assertSame('2026-11-19 10:00:00', $target->dispatch_due_at->format('Y-m-d H:i:s'));
        self::assertSame(1, $target->monitoring_reason->value);
        $this->travelBack();
    }

    public function test_later_acceptance_never_creates_a_retroactive_deadline(): void
    {
        $this->travelTo(Carbon::parse('2026-11-18 08:00:00', 'UTC'));
        $policy = $this->service->publishPolicy($this->staff, $this->policy(['dispatch_hours' => 24]));
        $order = $this->confirmedOrder('2026-11-18 09:00:00');
        $this->travelTo(now()->addHours(2));
        $this->service->acceptPolicy($this->seller, $policy->id, $policy->policy_hash);
        $projector = app(ServiceTargetProjector::class);
        $target = $projector->project($this->tenant->id, $order->id);
        self::assertSame(3, $target->monitoring_reason->value);
        self::assertNull($target->dispatch_due_at);
        self::assertSame($target->id, $projector->project($this->tenant->id, $order->id)->id);
        $this->travelBack();
    }

    public function test_equal_second_acceptance_cannot_prove_a_preexisting_dispatch_commitment(): void
    {
        $this->travelTo(Carbon::parse('2026-11-18 08:00:00', 'UTC'));
        $policy = $this->service->publishPolicy($this->staff, $this->policy(['dispatch_hours' => 24]));
        $this->service->acceptPolicy($this->seller, $policy->id, $policy->policy_hash);
        $order = $this->confirmedOrder('2026-11-18 08:00:00');
        $target = app(ServiceTargetProjector::class)->project($this->tenant->id, $order->id);
        self::assertSame(3, $target->monitoring_reason->value);
        self::assertNull($target->dispatch_due_at);
        $this->travelBack();
    }

    public function test_legacy_confirmation_without_history_never_invents_a_clock(): void
    {
        $order = Order::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id]);
        $target = app(ServiceTargetProjector::class)->project($this->tenant->id, $order->id);
        self::assertSame(5, $target->monitoring_reason->value);
        self::assertNull($target->confirmed_at);
        self::assertNull($target->dispatch_due_at);
    }

    public function test_parcel_dispatch_or_label_is_not_whole_order_dispatch_evidence(): void
    {
        $order = $this->confirmedOrder('2026-11-18 10:00:00');
        DB::table('shipments')->insert(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'order_id' => $order->id, 'status' => 4, 'shipped_at' => '2026-11-18 11:00:00', 'created_at' => now(), 'updated_at' => now()]);
        $target = app(ServiceTargetProjector::class)->project($this->tenant->id, $order->id);
        self::assertNull($target->dispatched_at);
        self::assertSame(1, $target->dispatch_evidence->value);
    }

    public function test_dispatch_evidence_uses_observed_history_and_cancellation_does_not_imply_vendor_fault(): void
    {
        $order = $this->confirmedOrder('2026-11-18 10:00:00');
        DB::table('order_status_history')->insert([
            ['tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'from_status' => 'processing', 'to_status' => 'shipped', 'created_at' => '2026-11-18 12:00:00', 'changed_by_type' => null, 'changed_by_id' => null],
            ['tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'from_status' => 'shipped', 'to_status' => 'cancelled', 'created_at' => '2026-11-18 13:00:00', 'changed_by_type' => User::class, 'changed_by_id' => 8],
        ]);
        $target = app(ServiceTargetProjector::class)->project($this->tenant->id, $order->id);
        self::assertSame('2026-11-18 12:00:00', $target->dispatched_at->format('Y-m-d H:i:s'));
        self::assertSame(2, $target->dispatch_evidence->value);
        self::assertSame(OperationsActorType::CUSTOMER, $target->cancellation_actor_type);
    }

    public function test_target_projector_cannot_read_another_store_order(): void
    {
        $order = $this->confirmedOrder('2026-11-18 10:00:00');
        self::assertNull(app(ServiceTargetProjector::class)->project($this->tenant->id + 100, $order->id));
    }

    public function test_case_history_is_bounded_and_cursor_retains_older_evidence(): void
    {
        $case = $this->service->openCase($this->staff, $this->opening());
        for ($revision = 1; $revision <= 102; $revision++) {
            $case = $this->service->respond($this->seller, $case->id, $this->command($revision));
        }
        self::assertCount(100, $case->events);
        $older = $this->service->caseEvents($this->seller, $case->id, (int) $case->events->min('id'), 100);
        self::assertCount(3, $older);
        self::assertSame(1, $older->last()->result_revision);
    }

    public function test_late_dispatch_case_requires_an_existing_accepted_historical_target(): void
    {
        $this->travelTo(Carbon::parse('2026-11-18 08:00:00', 'UTC'));
        $policy = $this->service->publishPolicy($this->staff, $this->policy(['dispatch_hours' => 1]));
        $this->service->acceptPolicy($this->seller, $policy->id, $policy->policy_hash);
        $order = $this->confirmedOrder('2026-11-18 09:00:00');
        app(ServiceTargetProjector::class)->project($this->tenant->id, $order->id);
        $this->travelTo(now()->addHours(3));
        $case = $this->service->openCase($this->staff, $this->opening(['kind' => 1, 'source_id' => $order->id]));
        self::assertSame($order->id, $case->order_id);
        self::assertSame(1, $case->kind->value);
        $this->travelBack();
    }

    public function test_an_unmonitored_order_cannot_be_opened_as_a_late_dispatch_violation(): void
    {
        $order = $this->confirmedOrder('2026-11-18 09:00:00');
        app(ServiceTargetProjector::class)->project($this->tenant->id, $order->id);
        $this->expectException(ValidationException::class);
        $this->service->openCase($this->staff, $this->opening(['kind' => 1, 'source_id' => $order->id]));
    }

    private function opening(array $changes = []): array
    {
        return [...['idempotency_key' => (string) Str::uuid(), 'vendor_id' => $this->vendor->id, 'kind' => 4, 'title' => 'Review a synthetic service concern', 'message' => 'Please review this concern without changing any financial record.'], ...$changes];
    }

    private function command(int $revision, array $changes = []): array
    {
        return [...['expected_revision' => $revision, 'idempotency_key' => (string) Str::uuid(), 'message' => 'A clear explanation from the responsible review team.'], ...$changes];
    }

    public function test_policy_publication_is_versioned_and_same_request_never_creates_another_version(): void
    {
        $input = $this->policy();
        $first = $this->service->publishPolicy($this->staff, $input);
        $repeat = $this->service->publishPolicy($this->staff, array_reverse($input, true));
        self::assertSame($first->id, $repeat->id);
        self::assertSame(1, ServicePolicy::count());
        self::assertNull($first->dispatch_hours);
        $next = $this->service->publishPolicy($this->staff, $this->policy(['dispatch_hours' => 72]));
        self::assertSame(2, $next->version);
        self::assertNotSame($first->policy_hash, $next->policy_hash);
        self::assertNull($first->fresh()->dispatch_hours);
    }

    public function test_changed_policy_body_cannot_reuse_a_saved_request_key(): void
    {
        $input = $this->policy();
        $this->service->publishPolicy($this->staff, $input);
        $this->expectException(OperationsException::class);
        $this->expectExceptionCode(409);
        $this->service->publishPolicy($this->staff, [...$input, 'dispatch_hours' => 48]);
    }

    public function test_vendor_accepts_exact_version_once_and_later_publication_does_not_rewrite_evidence(): void
    {
        $policy = $this->service->publishPolicy($this->staff, $this->policy());
        $first = $this->service->acceptPolicy($this->seller, (int) $policy->id, $policy->policy_hash);
        $repeat = $this->service->acceptPolicy($this->seller, (int) $policy->id, $policy->policy_hash);
        self::assertSame($first->id, $repeat->id);
        $next = $this->service->publishPolicy($this->staff, $this->policy(['dispatch_hours' => 48]));
        self::assertSame($next->id, $this->service->currentPolicy($this->seller)['policy']->id);
        self::assertNull($this->service->currentPolicy($this->seller)['acceptance']);
        self::assertSame($first->id, $this->service->acceptPolicy($this->seller, (int) $policy->id, $policy->policy_hash)->id);
        self::assertSame(1, PolicyAcceptance::count());
    }

    public function test_unaccepted_old_policy_requires_reading_the_current_version(): void
    {
        $old = $this->service->publishPolicy($this->staff, $this->policy());
        $this->service->publishPolicy($this->staff, $this->policy(['dispatch_hours' => 48]));
        $this->expectException(OperationsException::class);
        $this->expectExceptionCode(409);
        $this->service->acceptPolicy($this->seller, (int) $old->id, $old->policy_hash);
    }

    public function test_required_expiry_types_must_be_required_document_types(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->publishPolicy($this->staff, $this->policy(['required_document_types' => [1], 'required_expiry_types' => [2]]));
    }

    public function test_case_opening_is_idempotent_and_has_a_responsible_reviewer(): void
    {
        $input = $this->opening();
        $case = $this->service->openCase($this->staff, $input);
        self::assertTrue($case->wasRecentlyCreated);
        self::assertSame($this->staff->actorId, (int) $case->owner_id);
        self::assertSame(ServiceCaseStatus::OPEN, $case->status);
        $repeat = $this->service->openCase($this->staff, [...$input, 'idempotency_key' => strtoupper($input['idempotency_key'])]);
        self::assertSame($case->id, $repeat->id);
        self::assertFalse($repeat->wasRecentlyCreated);
        self::assertSame(1, ServiceCase::count());
        self::assertSame(1, ServiceCaseEvent::count());
    }

    public function test_stale_review_never_overwrites_a_vendor_response(): void
    {
        $case = $this->service->openCase($this->staff, $this->opening());
        $this->service->respond($this->seller, (int) $case->id, $this->command(1, ['intent' => 1]));
        try {
            $this->service->review($this->staff, (int) $case->id, $this->command(1, ['outcome' => 3]));
            self::fail('Stale review must be rejected.');
        } catch (OperationsException $e) {
            self::assertSame('revision_conflict', $e->reason);
        }
        self::assertSame(ServiceCaseStatus::RESPONSE_RECEIVED, $case->fresh()->status);
        self::assertSame(2, ServiceCaseEvent::count());
    }

    public function test_vendor_can_appeal_a_recorded_warning_even_after_resolution_only_once(): void
    {
        $case = $this->service->openCase($this->staff, $this->opening());
        $this->service->review($this->staff, (int) $case->id, $this->command(1, ['outcome' => 3]));
        $this->service->review($this->staff, (int) $case->id, $this->command(2, ['outcome' => 4]));
        $appeal = $this->command(3, ['intent' => 2]);
        $result = $this->service->respond($this->seller, (int) $case->id, $appeal);
        self::assertSame(ServiceCaseStatus::RESPONSE_RECEIVED, $result->status);
        self::assertSame(4, $result->revision);
        $this->service->respond($this->seller, (int) $case->id, array_reverse($appeal, true));
        self::assertSame(4, ServiceCaseEvent::count());
        self::assertSame(2, DB::table('tenant_vendors')->where('tenant_id', $this->tenant->id)->where('vendor_id', $this->vendor->id)->value('status'));
        $this->expectException(OperationsException::class);
        $this->service->respond($this->seller, (int) $case->id, $this->command(4, ['intent' => 2]));
    }

    public function test_replayed_case_message_accepts_equivalent_revision_representation_without_duplicate_event(): void
    {
        $case = $this->service->openCase($this->staff, $this->opening());
        $input = $this->command(1, ['intent' => 1]);
        $this->service->respond($this->seller, (int) $case->id, $input);
        $again = $this->service->respond($this->seller, (int) $case->id, [...array_reverse($input, true), 'expected_revision' => '1']);
        self::assertSame(2, $again->revision);
        self::assertSame(2, ServiceCaseEvent::count());
    }

    public function test_changed_message_cannot_reuse_a_recorded_event_key(): void
    {
        $case = $this->service->openCase($this->staff, $this->opening());
        $input = $this->command(1, ['intent' => 1]);
        $this->service->respond($this->seller, (int) $case->id, $input);
        $this->expectException(OperationsException::class);
        $this->expectExceptionCode(409);
        $this->service->respond($this->seller, (int) $case->id, [...$input, 'message' => 'A different explanation must use a new request key.']);
    }

    public function test_vendor_cannot_review_its_own_case(): void
    {
        $case = $this->service->openCase($this->staff, $this->opening());
        $this->expectException(OperationsException::class);
        $this->expectExceptionCode(403);
        $this->service->review($this->seller, (int) $case->id, $this->command(1, ['outcome' => 5]));
    }

    public function test_missing_relationship_is_not_found_before_creating_a_case(): void
    {
        $other = Vendor::create(['slug' => 'unlinked-vendor', 'email' => 'unlinked@example.test', 'phone' => '+201500000001', 'is_active' => 1]);
        $this->expectException(ModelNotFoundException::class);
        $this->service->openCase($this->staff, $this->opening(['vendor_id' => $other->id]));
    }

    public function test_suspended_workspace_cannot_respond_or_read_case_details(): void
    {
        $case = $this->service->openCase($this->staff, $this->opening());
        DB::table('tenant_vendors')->where('tenant_id', $this->tenant->id)->where('vendor_id', $this->vendor->id)->update(['status' => 3]);
        $this->expectException(ModelNotFoundException::class);
        $this->service->showCase($this->seller, (int) $case->id);
    }

    public function test_assignment_records_due_date_changes_without_issuing_a_warning(): void
    {
        $case = $this->service->openCase($this->staff, $this->opening());
        $input = $this->command(1, ['owner_id' => $this->staff->actorId, 'due_at' => '2026-12-01T12:00:00+02:00']);
        $result = $this->service->assign($this->staff, (int) $case->id, $input);
        self::assertSame(ServiceCaseStatus::OPEN, $result->status);
        self::assertSame('2026-12-01 10:00:00', $result->due_at->utc()->toDateTimeString());
        self::assertSame(5, ServiceCaseEvent::latest('id')->first()->event_kind->value);
        self::assertSame('2026-12-01 10:00:00', ServiceCaseEvent::latest('id')->first()->changes['due_at']['to']);
    }
}
