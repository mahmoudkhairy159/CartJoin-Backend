<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Contracts\VendorDocumentServiceInterface;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorDocument;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

final class VendorDocumentExpiryTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private Admin $reviewer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-18 12:00:00', 'UTC'));
        Storage::fake('s3');
        $this->vendor = Vendor::create(['slug' => 'expiry-vendor', 'email' => 'expiry@example.test', 'phone' => '+2000000021', 'is_active' => 1]);
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);
        $this->reviewer = Admin::create(['name' => 'Reviewer', 'username' => 'expiry-reviewer', 'email' => 'reviewer@example.test', 'phone' => '+2000000022', 'password' => 'Secret-1!', 'role_id' => $role->id, 'is_active' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function document(?string $expiry, int $status = 1): VendorDocument
    {
        return VendorDocument::create(['vendor_id' => $this->vendor->id, 'type' => 1, 'status' => $status, 'path' => 'vendor-documents/synthetic.pdf', 'expires_on' => $expiry]);
    }

    public function test_expiry_is_valid_through_its_utc_calendar_day_and_unknown_is_not_fabricated(): void
    {
        $today = $this->document('2026-11-18', 2);
        self::assertFalse($today->isExpired());
        self::assertTrue($today->expiresSoon());
        self::assertFalse($this->document(null)->isExpired());
        self::assertFalse($this->document(null)->expiresSoon());
        Carbon::setTestNow(Carbon::parse('2026-11-19 00:00:00', 'UTC'));
        self::assertTrue($today->isExpired());
        self::assertFalse($today->expiresSoon());
    }

    public function test_admin_cannot_approve_expired_evidence_through_either_write_path(): void
    {
        $doc = $this->document('2026-11-17');
        $this->actingAs($this->reviewer, 'admin-api')->postJson('/api/admin/v1/vendor-documents/'.$doc->id.'/approve', ['status' => 2])->assertUnprocessable()->assertJsonValidationErrors('expires_on');
        $this->putJson('/api/admin/v1/vendor-documents/'.$doc->id, ['status' => 2])->assertUnprocessable();
        self::assertSame(1, $doc->fresh()->status->value);
    }

    public function test_expired_approved_record_cannot_silently_remain_approved_after_edit(): void
    {
        $doc = $this->document('2026-11-17', 2);
        $this->actingAs($this->reviewer, 'admin-api')->putJson('/api/admin/v1/vendor-documents/'.$doc->id, ['type' => 1])->assertUnprocessable();
        $this->postJson('/api/admin/v1/vendor-documents/'.$doc->id.'/reject', ['status' => 3])->assertOk();
        self::assertSame(3, $doc->fresh()->status->value);
    }

    public function test_approval_and_expiry_are_distinct_in_the_read_resource(): void
    {
        $doc = $this->document('2026-11-17', 2);
        $this->actingAs($this->reviewer, 'admin-api')->getJson('/api/admin/v1/vendor-documents/'.$doc->id)->assertOk()->assertJsonPath('data.status', 2)->assertJsonPath('data.expires_on', '2026-11-17')->assertJsonPath('data.is_expired', true)->assertJsonPath('data.expires_soon', false);
        self::assertSame(2, $doc->fresh()->status->value);
    }

    public function test_expiry_queue_filters_do_not_mix_another_vendor(): void
    {
        $this->document('2026-11-17');
        $this->document('2026-11-18');
        $this->document('2026-12-19');
        $this->document(null);
        $other = Vendor::create(['slug' => 'another-expiry', 'email' => 'another@example.test', 'phone' => '+2000000023', 'is_active' => 1]);
        VendorDocument::create(['vendor_id' => $other->id, 'type' => 1, 'status' => 1, 'path' => 'other.pdf', 'expires_on' => '2026-11-16']);
        $service = app(VendorDocumentServiceInterface::class);
        self::assertSame(1, $service->listByVendorId($this->vendor->id, ['expiry' => 'expired'])->total());
        self::assertSame(1, $service->listByVendorId($this->vendor->id, ['expiry' => 'expiring'])->total());
        self::assertSame(1, $service->listByVendorId($this->vendor->id, ['expiry' => 'undated'])->total());
    }

    public function test_admin_cannot_reassign_a_compliance_record_to_another_vendor(): void
    {
        $doc = $this->document('2027-01-01');
        $other = Vendor::create(['slug' => 'move-expiry', 'email' => 'move@example.test', 'phone' => '+2000000024', 'is_active' => 1]);
        $this->actingAs($this->reviewer, 'admin-api')->putJson('/api/admin/v1/vendor-documents/'.$doc->id, ['vendor_id' => $other->id])->assertUnprocessable()->assertJsonValidationErrors('vendor_id');
        self::assertSame($this->vendor->id, $doc->fresh()->vendor_id);
    }

    public function test_replacement_requires_review_without_erasing_previous_approval_when_upload_fails(): void
    {
        $doc = $this->document('2027-01-01', 2);
        $this->actingAs($this->reviewer, 'admin-api')->put('/api/admin/v1/vendor-documents/'.$doc->id, ['path' => UploadedFile::fake()->create('invalid.exe', 1, 'application/octet-stream')], ['Accept' => 'application/json'])->assertUnprocessable();
        self::assertSame(2, $doc->fresh()->status->value);
        self::assertSame('vendor-documents/synthetic.pdf', $doc->fresh()->path);
        $this->actingAs($this->reviewer, 'admin-api')->put('/api/admin/v1/vendor-documents/'.$doc->id, ['path' => UploadedFile::fake()->create('replacement.pdf', 1, 'application/pdf')], ['Accept' => 'application/json'])->assertOk();
        self::assertSame(1, $doc->fresh()->status->value);
        self::assertNotSame('vendor-documents/synthetic.pdf', $doc->fresh()->path);
    }

    public function test_vendor_upload_remains_pending_and_uses_its_own_identity(): void
    {
        $tenant = Tenant::factory()->create();
        TenantVendor::create(['tenant_id' => $tenant->id, 'vendor_id' => $this->vendor->id, 'status' => 2]);
        $role = VendorRole::create(['vendor_id' => $this->vendor->id, 'permission_type' => VendorRole::PERMISSION_TYPE_ALL]);
        $staff = VendorAdmin::create(['vendor_id' => $this->vendor->id, 'role_id' => $role->id, 'name' => 'Synthetic uploader', 'email' => 'uploader@example.test', 'phone' => '+2000000025', 'password' => 'Secret-1!', 'is_active' => 1]);
        $this->actingAs($staff, 'vendor-api')->withHeader('X-Tenant-ID', (string) $tenant->id)->post('/api/vendor/v1/vendor-documents', ['vendor_id' => 999999, 'status' => 2, 'type' => 1, 'expires_on' => '2026-11-17', 'path' => UploadedFile::fake()->create('expired.pdf', 1, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated();
        $doc = VendorDocument::sole();
        self::assertSame($this->vendor->id, $doc->vendor_id);
        self::assertSame(1, $doc->status->value);
        self::assertTrue($doc->isExpired());
    }

    public function test_invalid_calendar_date_is_rejected_and_approval_route_requires_authentication(): void
    {
        $doc = $this->document(null);
        $this->postJson('/api/admin/v1/vendor-documents/'.$doc->id.'/approve', ['status' => 2])->assertUnauthorized();
        $this->actingAs($this->reviewer, 'admin-api')->putJson('/api/admin/v1/vendor-documents/'.$doc->id, ['expires_on' => '2026-02-30'])->assertUnprocessable()->assertJsonValidationErrors('expires_on');
    }

    public function test_generic_update_permission_does_not_grant_document_approval(): void
    {
        $doc = $this->document('2027-01-01');
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => ['vendor-documents.update']]);
        $restricted = Admin::create(['name' => 'Metadata editor', 'username' => 'metadata-editor', 'email' => 'metadata@example.test', 'phone' => '+2000000026', 'password' => 'Secret-1!', 'role_id' => $role->id, 'is_active' => 1]);
        $this->actingAs($restricted, 'admin-api')->postJson('/api/admin/v1/vendor-documents/'.$doc->id.'/approve', ['status' => 2])->assertForbidden();
        $this->putJson('/api/admin/v1/vendor-documents/'.$doc->id, ['status' => 2])->assertForbidden();
        self::assertSame(1, $doc->fresh()->status->value);
    }

    public function test_expiry_migration_reverses_without_dropping_document_records(): void
    {
        $doc = $this->document('2027-01-01');
        $migration = require base_path('Modules/Vendor/Database/migrations/2026_11_18_060000_add_expiry_to_vendor_documents_table.php');
        $migration->down();
        self::assertFalse(Schema::hasColumn('vendor_documents', 'expires_on'));
        self::assertDatabaseHas('vendor_documents', ['id' => $doc->id]);
        $migration->up();
        self::assertTrue(Schema::hasColumn('vendor_documents', 'expires_on'));
    }

    public function test_changing_an_expiry_without_explicit_review_resets_approval(): void
    {
        $doc = $this->document('2027-01-01', 2);
        $this->actingAs($this->reviewer, 'admin-api')->putJson('/api/admin/v1/vendor-documents/'.$doc->id, ['expires_on' => null])->assertOk();
        self::assertSame(1, $doc->fresh()->status->value);
        self::assertNull($doc->fresh()->expires_on);
    }

    public function test_admin_create_defaults_a_nullable_status_to_pending(): void
    {
        $this->actingAs($this->reviewer, 'admin-api')->post('/api/admin/v1/vendor-documents', ['vendor_id' => $this->vendor->id, 'type' => 1, 'status' => null, 'expires_on' => null, 'path' => UploadedFile::fake()->create('undated.pdf', 1, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated();
        self::assertSame(1, VendorDocument::sole()->status->value);
    }
}
