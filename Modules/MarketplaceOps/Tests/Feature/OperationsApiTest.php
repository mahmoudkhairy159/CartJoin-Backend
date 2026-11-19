<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Currency\App\Models\Currency;
use Modules\MarketplaceOps\App\Models\ServiceCaseEvent;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorDocument;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

final class OperationsApiTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantAdmin $staff;

    private Vendor $vendor;

    private VendorAdmin $seller;

    private const TENANT = '/api/tenant/v1/marketplace-operations';

    private const VENDOR = '/api/vendor/v1/marketplace-operations';

    private const ADMIN = '/api/admin/v1/marketplace-operations';

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true]);
        $this->tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 1]);
        $this->staff = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->vendor = Vendor::create(['slug' => 'api-operations-seller', 'email' => 'ops-api@example.test', 'phone' => '+2010000033', 'is_active' => 1]);
        $vendorRole = VendorRole::create(['vendor_id' => $this->vendor->id, 'permission_type' => 1]);
        $this->seller = VendorAdmin::create(['vendor_id' => $this->vendor->id, 'role_id' => $vendorRole->id, 'name' => 'Synthetic seller', 'email' => 'ops-seller@example.test', 'password' => 'Secret-1!', 'is_active' => 1, 'blocked' => 0]);
        TenantVendor::create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'status' => 2]);
    }

    private function opening(): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'vendor_id' => $this->vendor->id, 'kind' => 4, 'title' => 'Synthetic service review', 'message' => 'Review this synthetic concern without any financial consequence.'];
    }

    private function openCase(): int
    {
        return $this->actingAs($this->staff, 'tenant-api')->postJson(self::TENANT.'/cases', $this->opening())->assertCreated()->json('data.id');
    }

    public function test_all_surfaces_require_authentication(): void
    {
        foreach ([self::TENANT, self::VENDOR, self::ADMIN] as $prefix) {
            $this->getJson($prefix.'/summary')->assertUnauthorized();
        }
    }

    public function test_vendor_finance_reconciliation_queues_are_unavailable_even_with_full_vendor_access(): void
    {
        $this->actingAs($this->seller, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        foreach (['cod-reconciliation', 'payment-reconciliation', 'refund-reconciliation'] as $queue) {
            $this->getJson(self::VENDOR.'/queues/'.$queue)->assertNotFound();
            $this->getJson('/api/vendor/v1/'.$queue)->assertNotFound();
        }
    }

    public function test_legacy_cod_attention_remains_store_scoped_and_readable_with_bosta_disabled(): void
    {
        config(['shippingprovider.bosta.enabled' => false]);
        Http::preventStrayRequests();
        $other = Tenant::factory()->create();
        $lineIds = [];
        foreach ([$this->tenant, $other] as $tenant) {
            $lineIds[$tenant->id] = DB::table('bosta_remittance_lines')->insertGetId([
                'tenant_id' => $tenant->id,
                'binding_id' => 1,
                'tracking_number' => 'SYNTHETIC-LEGACY-'.$tenant->id,
                'transfer_reference' => 'LEGACY-TRANSFER',
                'source_hash' => str_repeat('a', 64),
                'collected_amount' => '50.00',
                'fee_amount' => '2.00',
                'net_amount' => '48.00',
                'transferred_at' => '2026-11-19',
                'status' => 1,
                'submitted_by_id' => $this->staff->id,
                'checked_by_id' => $this->staff->id,
                'checked_at' => now(),
            ]);
        }

        $this->actingAs($this->staff, 'tenant-api')->getJson(self::TENANT.'/queues/cod-reconciliation')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.source_id', $lineIds[$this->tenant->id])
            ->assertJsonMissingPath('data.items.0.tracking_number');
        Http::assertNothingSent();
    }

    public function test_view_permission_never_grants_case_review(): void
    {
        $id = $this->openCase();
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 2, 'permissions' => ['marketplace-operations.show']]);
        $viewer = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->actingAs($viewer, 'tenant-api')->getJson(self::TENANT.'/cases/'.$id)->assertOk();
        $this->postJson(self::TENANT.'/cases/'.$id.'/review', ['expected_revision' => 1, 'outcome' => 3, 'idempotency_key' => (string) Str::uuid(), 'message' => 'A synthetic warning for review.'])->assertForbidden();
    }

    public function test_participant_picker_is_named_and_store_scoped_without_vendor_contacts(): void
    {
        $this->actingAs($this->staff, 'tenant-api')->getJson(self::TENANT.'/participants?search=')->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->actingAs($this->staff, 'tenant-api')->getJson(self::TENANT.'/participants?search=api-operations')
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $this->vendor->id)
            ->assertJsonPath('data.items.0.name', 'api-operations-seller')->assertJsonMissingPath('data.items.0.email')->assertJsonMissingPath('data.items.0.phone');
        $this->getJson(self::TENANT.'/participants?search=unrelated')->assertOk()->assertJsonPath('data.pagination.total', 0);
    }

    public function test_case_creation_rejects_caller_scope_and_returns_private_safe_resource(): void
    {
        $this->actingAs($this->staff, 'tenant-api')->postJson(self::TENANT.'/cases', [...$this->opening(), 'tenant_id' => $this->tenant->id])->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
        $this->postJson(self::TENANT.'/cases', $this->opening())->assertCreated()->assertJsonPath('data.status', 1)->assertJsonCount(1, 'data.events')
            ->assertJsonMissingPath('data.request_hash')->assertJsonMissingPath('data.idempotency_key')->assertJsonPath('data.events.0.actor_id', $this->staff->id)->assertJsonPath('data.events.0.actor_name', $this->staff->name);
    }

    public function test_another_store_cannot_read_case_or_history(): void
    {
        $id = $this->openCase();
        $other = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $other->id, 'permission_type' => 1]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $other->id, 'role_id' => $role->id]);
        $this->actingAs($staff, 'tenant-api')->getJson(self::TENANT.'/cases/'.$id)->assertNotFound();
        $this->getJson(self::TENANT.'/cases/'.$id.'/events')->assertNotFound();
    }

    public function test_history_actor_metadata_never_resolves_a_foreign_store_reviewer(): void
    {
        $id = $this->openCase();
        $other = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $other->id, 'permission_type' => 1]);
        $foreign = TenantAdmin::factory()->create(['tenant_id' => $other->id, 'role_id' => $role->id, 'name' => 'Foreign store reviewer']);
        ServiceCaseEvent::create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'case_id' => $id,
            'event_kind' => 2, 'actor_type' => 2, 'actor_id' => $foreign->id, 'from_status' => 1, 'to_status' => 1, 'result_revision' => 1,
            'idempotency_key' => (string) Str::uuid(), 'payload_hash' => str_repeat('d', 64), 'note' => 'Synthetic malformed legacy actor reference.', 'occurred_at' => now()]);
        $response = $this->actingAs($this->staff, 'tenant-api')->getJson(self::TENANT.'/cases/'.$id)->assertOk()
            ->assertJsonPath('data.events.1.actor_id', null)->assertJsonPath('data.events.1.actor_name', null);
        self::assertStringNotContainsString('Foreign store reviewer', $response->getContent());
    }

    public function test_vendor_reads_and_responds_without_internal_staff_ids(): void
    {
        $id = $this->openCase();
        $this->actingAs($this->seller, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson(self::VENDOR.'/cases/'.$id)->assertOk()->assertJsonMissingPath('data.owner_id')->assertJsonMissingPath('data.events.0.changes.owner_id')->assertJsonMissingPath('data.events.0.actor_id')->assertJsonMissingPath('data.events.0.actor_name');
        $input = ['expected_revision' => 1, 'intent' => 1, 'idempotency_key' => (string) Str::uuid(), 'message' => 'The synthetic vendor has provided an explanation.'];
        $this->postJson(self::VENDOR.'/cases/'.$id.'/responses', $input)->assertOk()->assertJsonPath('data.revision', 2)->assertJsonPath('data.status', 2);
        $this->postJson(self::VENDOR.'/cases/'.$id.'/responses', $input)->assertOk()->assertJsonPath('data.revision', 2);
    }

    public function test_vendor_cannot_choose_an_unapproved_workspace(): void
    {
        $this->actingAs($this->seller, 'vendor-api')->withHeader('X-Tenant-ID', (string) ($this->tenant->id + 100))
            ->getJson(self::VENDOR.'/summary')->assertNotFound();
    }

    public function test_platform_review_is_separate_from_store_policy_publication(): void
    {
        $id = $this->openCase();
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);
        $admin = Admin::factory()->create(['role_id' => $role->id]);
        $this->actingAs($admin, 'admin-api')->getJson(self::ADMIN.'/cases/'.$id)->assertOk();
        $this->postJson(self::ADMIN.'/cases/'.$id.'/review', ['expected_revision' => 1, 'outcome' => 5, 'idempotency_key' => (string) Str::uuid(), 'message' => 'Reviewed and dismissed the synthetic service concern.'])->assertOk()->assertJsonPath('data.status', 5);
        $this->postJson(self::ADMIN.'/policies', [])->assertNotFound();
    }

    public function test_platform_read_filter_narrows_cases_summary_and_queues_without_becoming_write_scope(): void
    {
        $this->openCase();
        $other = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $other->id, 'permission_type' => 1]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $other->id, 'role_id' => $role->id]);
        TenantVendor::create(['tenant_id' => $other->id, 'vendor_id' => $this->vendor->id, 'status' => 2]);
        $otherCase = $this->actingAs($staff, 'tenant-api')->postJson(self::TENANT.'/cases', $this->opening())->assertCreated()->json('data.id');
        $pending = Vendor::create(['slug' => 'pending-ops-participant', 'email' => 'pending-ops@example.test', 'phone' => '+2010000066', 'is_active' => 1]);
        TenantVendor::create(['tenant_id' => $other->id, 'vendor_id' => $pending->id, 'status' => 1]);
        $adminRole = Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);
        $admin = Admin::factory()->create(['role_id' => $adminRole->id]);
        $this->actingAs($admin, 'admin-api')->getJson(self::ADMIN.'/cases?tenantId='.$this->tenant->id)->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.tenant_id', $this->tenant->id);
        $this->getJson(self::ADMIN.'/summary?tenantId='.$this->tenant->id)->assertOk()->assertJsonPath('data.cases.open', 1);
        $this->getJson(self::ADMIN.'/queues/participation?tenantId='.$this->tenant->id)->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->getJson(self::ADMIN.'/queues/participation?tenantId='.$other->id)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->getJson(self::ADMIN.'/cases/'.$otherCase.'?tenantId='.$this->tenant->id)->assertUnprocessable()->assertJsonValidationErrors('tenantId');
        $this->postJson(self::ADMIN.'/cases/'.$otherCase.'/review', ['expected_revision' => 1, 'outcome' => 5, 'idempotency_key' => (string) Str::uuid(), 'message' => 'A review still belongs to its saved case.', 'tenantId' => $this->tenant->id])->assertUnprocessable()->assertJsonValidationErrors('tenantId');
    }

    public function test_store_and_vendor_readers_cannot_supply_a_tenant_filter(): void
    {
        $this->actingAs($this->staff, 'tenant-api')->getJson(self::TENANT.'/cases?tenantId=999')->assertUnprocessable()->assertJsonValidationErrors('tenantId');
        $this->actingAs($this->seller, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id)->getJson(self::VENDOR.'/summary?tenantId=999')->assertUnprocessable()->assertJsonValidationErrors('tenantId');
    }

    public function test_case_list_filters_are_scoped_and_join_columns_are_unambiguous(): void
    {
        $this->openCase();
        $this->getJson(self::TENANT.'/cases?vendor_id='.$this->vendor->id.'&case_status=1')->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->getJson(self::TENANT.'/cases?case_status=4')->assertOk()->assertJsonPath('data.pagination.total', 0);
    }

    public function test_operational_queues_do_not_copy_global_document_files_or_another_vendor(): void
    {
        VendorDocument::create(['vendor_id' => $this->vendor->id, 'type' => 1, 'status' => 2, 'path' => 'private/no-external-fetch.pdf', 'expires_on' => now('UTC')->addDays(5)->toDateString()]);
        $other = Vendor::create(['slug' => 'foreign-queue-vendor', 'email' => 'foreign@example.test', 'phone' => '+2010000044', 'is_active' => 1]);
        TenantVendor::create(['tenant_id' => $this->tenant->id, 'vendor_id' => $other->id, 'status' => 2]);
        VendorDocument::create(['vendor_id' => $other->id, 'type' => 1, 'status' => 1, 'path' => 'private/foreign.pdf', 'expires_on' => now('UTC')->subDay()->toDateString()]);
        $response = $this->actingAs($this->seller, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson(self::VENDOR.'/queues/document-expiry')->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonMissingPath('data.items.0.path')->assertJsonMissingPath('data.items.0.url');
        self::assertStringNotContainsString('private/', $response->getContent());
    }

    public function test_all_queue_projections_compile_and_keep_an_unknown_queue_private(): void
    {
        $this->actingAs($this->staff, 'tenant-api');
        foreach (['late-dispatch', 'document-expiry', 'required-evidence', 'participation', 'offers-under-review', 'publication-corrections', 'open-returns', 'payout-exceptions'] as $queue) {
            $this->getJson(self::TENANT.'/queues/'.$queue)->assertOk()->assertJsonPath('data.pagination.total', 0);
        }
        $this->getJson(self::TENANT.'/queues/not-a-source')->assertNotFound();
    }

    public function test_payout_queue_keeps_decimal_money_and_currency_without_bank_or_buyer_data(): void
    {
        $currency = Currency::factory()->create(['code' => 'EGP']);
        DB::table('payouts')->insert(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'payout_number' => 'SYNTHETIC-HELD', 'amount' => '25.50', 'currency_id' => $currency->id, 'status' => 3, 'destination_snapshot' => '{"private":"excluded"}', 'proof_reference' => 'excluded-private-proof', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->staff, 'tenant-api')->getJson(self::TENANT.'/queues/payout-exceptions')->assertOk()
            ->assertJsonPath('data.items.0.amount', '25.50')->assertJsonPath('data.items.0.currency_code', 'EGP')
            ->assertJsonMissingPath('data.items.0.destination_snapshot')->assertJsonMissingPath('data.items.0.proof_reference')->assertJsonMissingPath('data.items.0.user_id');
    }

    public function test_required_evidence_is_policy_specific_and_empty_or_undated_files_do_not_satisfy_expiry_requirements(): void
    {
        $this->actingAs($this->staff, 'tenant-api')->postJson(self::TENANT.'/policies', [
            'idempotency_key' => (string) Str::uuid(), 'en' => ['title' => 'Synthetic evidence requirements', 'body' => 'Synthetic local rules for testing evidence requirements only.'],
            'ar' => ['title' => 'متطلبات مستندات تجريبية', 'body' => 'قواعد محلية تجريبية لاختبار متطلبات المستندات فقط.'],
            'dispatch_hours' => null, 'required_document_types' => [1, 2], 'required_expiry_types' => [1],
        ])->assertCreated();
        $document = VendorDocument::create(['vendor_id' => $this->vendor->id, 'type' => 1, 'status' => 2, 'path' => 'private/undated.pdf', 'expires_on' => null]);
        VendorDocument::create(['vendor_id' => $this->vendor->id, 'type' => 2, 'status' => 2, 'path' => '', 'expires_on' => null]);
        $this->getJson(self::TENANT.'/queues/required-evidence')->assertOk()->assertJsonPath('data.pagination.total', 2);
        $document->update(['expires_on' => now('UTC')->addDays(20)->toDateString()]);
        $this->getJson(self::TENANT.'/queues/required-evidence')->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.document_type', 2);
        $this->actingAs($this->seller, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson(self::VENDOR.'/queues/required-evidence')->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonMissingPath('data.items.0.path');
    }
}
