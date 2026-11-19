<?php

declare(strict_types=1);

namespace Modules\Product\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Core\App\Enums\ImportJobStatus;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Product\App\Contracts\ProductImportServiceInterface;
use Modules\Product\App\Contracts\ProductMediaServiceInterface;
use Modules\Product\App\Contracts\ProductReviewServiceInterface;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\Contracts\ProductVariantServiceInterface;
use Modules\Product\App\Contracts\VendorPublicationRequirementsInterface;
use Modules\Product\App\DTOs\ProductReviewContext;
use Modules\Product\App\Enums\ProductReviewAction;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Exceptions\ProductReviewConflict;
use Modules\Product\App\Imports\ProductImportSheet;
use Modules\Product\App\Jobs\ImportProductsJob;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductReviewEvent;
use Modules\Product\App\Repositories\ProductImportRepository;
use Modules\Product\App\Services\ProductImportService;
use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

final class ProductReviewWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantAdmin $publisher;

    private VendorAdmin $seller;

    private Product $product;

    private ProductReviewServiceInterface $reviews;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true]);
        $this->tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 1]);
        $this->publisher = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $vendor = Vendor::factory()->create(['is_active' => 1]);
        $vendorRole = VendorRole::create(['vendor_id' => $vendor->id, 'permission_type' => 1]);
        $this->seller = VendorAdmin::factory()->create(['vendor_id' => $vendor->id, 'role_id' => $vendorRole->id, 'is_active' => 1, 'blocked' => 0]);
        TenantVendor::create(['tenant_id' => $this->tenant->id, 'vendor_id' => $vendor->id, 'status' => 2]);
        $this->asPublisher();
        DB::table('tenant_settings')->where('tenant_id', $this->tenant->id)->update(['vendor_marketplace_enabled' => 1]);
        $this->product = Product::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $vendor->id]);
        $this->reviews = app(ProductReviewServiceInterface::class);
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function asPublisher(?TenantAdmin $actor = null): void
    {
        app(TenantContextInterface::class)->end();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $this->actingAs($actor ?? $this->publisher, 'tenant-api');
    }

    private function asSeller(): void
    {
        app(TenantContextInterface::class)->end();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::VENDOR_ADMIN, Origin::UNIT_OF_WORK);
        $this->actingAs($this->seller, 'vendor-api');
    }

    private function command(string $message = 'Please review this synthetic catalog content.'): array
    {
        $state = $this->reviews->state($this->product->id);

        return ['idempotency_key' => (string) Str::uuid(), 'expected_revision' => $state['revision'], 'content_fingerprint' => $state['content_fingerprint'], 'message' => $message];
    }

    public function test_vendor_submission_rejection_correction_and_approval_preserve_every_receipt(): void
    {
        $this->asSeller();
        $submitted = $this->reviews->submit($this->product->id, $this->command());
        self::assertSame(ProductStatus::UNDER_REVIEW->value, $submitted['status']);
        $this->asPublisher();
        $rejected = $this->reviews->reject($this->product->id, $this->command('Explain the product dimensions before publication.'));
        self::assertSame(ProductStatus::DRAFT->value, $rejected['status']);
        self::assertSame(ProductReviewAction::REJECTED->value, $rejected['latest_event']['action']);
        $this->asSeller();
        self::assertTrue($this->reviews->state($this->product->id)['can_submit']);
        $this->reviews->edit($this->product->id, fn (Product $product) => $product->update(['weight' => '2.500']));
        $this->reviews->submit($this->product->id, $this->command('Dimensions corrected; please review the revised content.'));
        $this->asPublisher();
        $approved = $this->reviews->approve($this->product->id, $this->command('I reviewed the corrected dimensions and public content.'));
        self::assertSame(ProductStatus::ACTIVE->value, $approved['status']);
        self::assertSame([1, 3, 4, 1, 2], array_column($approved['events'], 'action'));
        self::assertSame(6, $approved['revision']);
        self::assertSame($this->publisher->name, $approved['latest_event']['actor_name']);
        self::assertNotNull($this->product->fresh()->published_at);
    }

    public function test_identical_retry_reuses_receipt_after_later_review_but_changed_payload_conflicts(): void
    {
        $this->asSeller();
        $command = $this->command();
        $first = $this->reviews->submit($this->product->id, $command);
        $this->asPublisher();
        $this->reviews->reject($this->product->id, $this->command('Supply clearer catalog information for the buyer.'));
        $this->asSeller();
        $repeat = $this->reviews->submit($this->product->id, $command);
        self::assertTrue($repeat['replayed']);
        self::assertSame($first['receipt']['id'], $repeat['receipt']['id']);
        self::assertSame(2, ProductReviewEvent::count());
        $this->expectException(ProductReviewConflict::class);
        $this->reviews->submit($this->product->id, [...$command, 'message' => 'A different request must not reuse the original receipt key.']);
    }

    public function test_material_edit_invalidates_a_stale_approval_and_hides_the_vendor_offer(): void
    {
        $this->asSeller();
        $this->reviews->submit($this->product->id, $this->command());
        $this->asPublisher();
        $stale = $this->command('Approve the earlier content that I inspected.');
        $this->asSeller();
        app(ProductServiceInterface::class)->updateOne(['sku' => 'CHANGED-SYNTHETIC-SKU'], $this->product->id);
        self::assertSame(ProductStatus::DRAFT, $this->product->fresh()->status);
        $this->asPublisher();
        try {
            $this->reviews->approve($this->product->id, $stale);
            self::fail('The reviewer must inspect the changed content.');
        } catch (ProductReviewConflict) {
            self::assertSame(0, ProductReviewEvent::where('action', ProductReviewAction::APPROVED)->count());
            self::assertNull($this->product->fresh()->published_at);
        }
    }

    public function test_changed_content_is_detected_even_without_a_revision_bump(): void
    {
        $stale = $this->command('I inspected this original product identity.');
        DB::table('products')->where('id', $this->product->id)->update(['sku' => 'BACKFILLED-CONTENT-CHANGE']);
        $this->expectException(ProductReviewConflict::class);
        $this->reviews->approve($this->product->id, $stale);
    }

    public function test_update_permission_does_not_grant_publication_or_review(): void
    {
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 2, 'permissions' => ['catalog.products.show', 'catalog.products.update']]);
        $writer = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->asPublisher($writer);
        self::assertFalse($this->reviews->state($this->product->id)['can_approve']);
        $command = $this->command();
        $this->expectException(AuthorizationException::class);
        $this->reviews->approve($this->product->id, $command);
    }

    public function test_vendor_cannot_approve_its_own_product(): void
    {
        $this->asSeller();
        $command = $this->command();
        $this->expectException(AuthorizationException::class);
        $this->reviews->approve($this->product->id, $command);
    }

    public function test_vendor_history_omits_staff_identifiers_and_all_file_paths_and_request_hashes(): void
    {
        DB::table('product_images')->insert(['product_id' => $this->product->id, 'path' => 'private/synthetic/product-proof.jpg', 'sort_order' => 1, 'is_primary' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->asSeller();
        $this->reviews->submit($this->product->id, $this->command());
        $this->asPublisher();
        $this->reviews->reject($this->product->id, $this->command('Please correct the information attached to this image.'));
        $this->asSeller();
        $state = $this->reviews->state($this->product->id);
        self::assertArrayNotHasKey('actor_id', $state['latest_event']);
        self::assertArrayNotHasKey('actor_name', $state['latest_event']);
        $json = json_encode($state, JSON_THROW_ON_ERROR);
        foreach (['private/synthetic', 'payload_hash', 'idempotency_key', 'password'] as $private) {
            self::assertStringNotContainsString($private, $json);
        }
    }

    public function test_price_and_stock_servicing_does_not_change_the_review_fingerprint_or_published_state(): void
    {
        $approved = $this->reviews->approve($this->product->id, $this->command('I reviewed this tenant-curated offer before publishing.'));
        $this->asSeller();
        $this->reviews->edit($this->product->id, function (Product $product): void {
            $product->variants()->firstOrFail()->update(['price' => '24.90', 'compare_at_price' => '29.90']);
        }, false);
        $state = $this->reviews->state($this->product->id);
        self::assertSame($approved['content_fingerprint'], $state['content_fingerprint']);
        self::assertSame($approved['revision'], $state['revision']);
        self::assertSame(ProductStatus::ACTIVE->value, $state['status']);
        self::assertCount(1, $state['events']);
    }

    public function test_reviewer_from_another_store_cannot_read_or_review_the_product(): void
    {
        $other = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $other->id, 'permission_type' => 1]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $other->id, 'role_id' => $role->id]);
        app(TenantContextInterface::class)->end();
        app(TenantContextInterface::class)->initialize($other, Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $this->actingAs($actor, 'tenant-api');
        $this->expectException(ModelNotFoundException::class);
        $this->reviews->state($this->product->id);
    }

    public function test_reviewed_products_are_archived_instead_of_destroying_receipts(): void
    {
        $this->reviews->approve($this->product->id, $this->command('This offer has been inspected for publication.'));
        $deleted = false;
        $this->reviews->archiveOrDelete($this->product->id, function () use (&$deleted): bool {
            $deleted = true;

            return true;
        });
        self::assertFalse($deleted);
        self::assertSame(ProductStatus::ARCHIVED, $this->product->fresh()->status);
        self::assertSame(2, ProductReviewEvent::count());
    }

    public function test_receipts_cannot_be_rewritten(): void
    {
        $this->asSeller();
        $this->reviews->submit($this->product->id, $this->command());
        $this->expectException(\LogicException::class);
        ProductReviewEvent::firstOrFail()->update(['message' => 'Rewrite an earlier submission']);
    }

    public function test_http_review_requires_authentication_and_complete_explicit_command(): void
    {
        auth('tenant-api')->forgetUser();
        $this->getJson("/api/tenant/v1/product/products/{$this->product->id}/review")->assertUnauthorized();
        $this->withToken(auth('tenant-api')->login($this->publisher));
        $state = $this->getJson("/api/tenant/v1/product/products/{$this->product->id}/review")->assertOk()->json('data');
        $url = "/api/tenant/v1/product/products/{$this->product->id}/publish";
        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(['message', 'expected_revision', 'content_fingerprint', 'idempotency_key']);
        $command = ['idempotency_key' => (string) Str::uuid(), 'expected_revision' => $state['revision'], 'content_fingerprint' => $state['content_fingerprint'], 'message' => 'Reviewed the complete current catalog content.'];
        $this->postJson($url, [...$command, 'tenant_id' => $this->tenant->id])->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
        $first = $this->postJson($url, $command)->assertOk()->assertJsonPath('data.status', ProductStatus::ACTIVE->value)->json('data.receipt.id');
        $this->postJson($url, $command)->assertOk()->assertJsonPath('data.replayed', true)->assertJsonPath('data.receipt.id', $first);
        $this->postJson($url, [...$command, 'message' => 'Changed explanation using the same request key.'])->assertConflict();
        self::assertSame(1, ProductReviewEvent::count());
    }

    public function test_http_vendor_can_submit_but_cannot_use_tenant_review_routes(): void
    {
        $this->asSeller();
        $command = $this->command();
        auth('tenant-api')->forgetUser();
        $this->withToken(auth('vendor-api')->login($this->seller))->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $url = "/api/vendor/v1/product/products/{$this->product->id}";
        $this->getJson($url.'/review')->assertOk();
        $this->postJson($url.'/submit-for-review', $command)->assertOk()->assertJsonPath('data.status', ProductStatus::UNDER_REVIEW->value);
        $this->postJson("/api/tenant/v1/product/products/{$this->product->id}/publish", $command)->assertUnauthorized();
    }

    public function test_full_variant_price_form_with_unchanged_identity_does_not_require_publisher_authority(): void
    {
        $approved = $this->reviews->approve($this->product->id, $this->command('The full public catalog information has been reviewed.'));
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 2, 'permissions' => ['catalog.products.show', 'catalog.products.update']]);
        $writer = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->asPublisher($writer);
        $variant = $this->product->variants()->firstOrFail();
        app(ProductVariantServiceInterface::class)->updateVariant($this->product->id, $variant->id, [
            'sku' => $variant->sku, 'price' => '31.25', 'is_active' => (int) $variant->is_active,
            'attributeValues' => $variant->attributeValues()->pluck('attribute_values.id')->all(),
        ]);
        self::assertSame('31.25', $variant->fresh()->price);
        self::assertSame($approved['revision'], $this->reviews->state($this->product->id)['revision']);
        self::assertSame(ProductStatus::ACTIVE, $this->product->fresh()->status);
    }

    public function test_unauthorized_live_material_change_rolls_back_variant_and_review_history(): void
    {
        $this->reviews->approve($this->product->id, $this->command('The current public product identity has been reviewed.'));
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 2, 'permissions' => ['catalog.products.show', 'catalog.products.update']]);
        $this->asPublisher(TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]));
        $variant = $this->product->variants()->firstOrFail();
        $before = $variant->sku;
        try {
            app(ProductVariantServiceInterface::class)->updateVariant($this->product->id, $variant->id, ['sku' => 'UNAUTHORIZED-LIVE-IDENTITY']);
            self::fail('An update-only actor cannot approve new public content.');
        } catch (AuthorizationException) {
            self::assertSame($before, $variant->fresh()->sku);
            self::assertSame(1, ProductReviewEvent::count());
        }
    }

    public function test_unpublish_remains_possible_after_workspace_stops_accepting_new_vendor_sales(): void
    {
        $this->reviews->approve($this->product->id, $this->command('Approved while the store accepted vendor sales.'));
        DB::table('tenant_settings')->where('tenant_id', $this->tenant->id)->update(['vendor_marketplace_enabled' => 0]);
        $state = $this->reviews->unpublish($this->product->id);
        self::assertSame(ProductStatus::INACTIVE->value, $state['status']);
        self::assertNotEmpty($state['publication_errors']);
        self::assertSame(ProductReviewAction::INVALIDATED->value, $state['latest_event']['action']);
        $this->reviews->unpublish($this->product->id);
        self::assertSame(2, ProductReviewEvent::count());
    }

    public function test_import_keeps_external_activation_as_a_draft_with_actionable_row_result(): void
    {
        $journal = app(ProductImportRepository::class)->open(ProductReviewContext::authenticated(), 'private/synthetic-import.csv');
        $sheet = new ProductImportSheet($this->tenant->id, true, null, $journal->id);
        $sheet->collection(collect([collect(['sku' => $this->product->sku, 'type' => 1, 'status' => 2])]));
        self::assertSame(ProductStatus::DRAFT, $this->product->fresh()->status);
        self::assertNull($this->product->fresh()->published_at);
        self::assertSame(0, ProductReviewEvent::count());
        $result = app(ProductImportServiceInterface::class)->result($journal->id);
        self::assertSame(1, $result['error_count']);
        self::assertSame(2, $result['errors'][0]['row_number']);
        self::assertStringContainsString('draft', $result['errors'][0]['message']);
        self::assertStringNotContainsString('private/', json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function test_import_checks_product_quota_warnings_once_for_a_chunk_that_adds_products(): void
    {
        $this->mock(BillingNoticeServiceInterface::class)
            ->shouldReceive('queueQuotaWarnings')->once()->with((int) $this->tenant->id, 'products');
        $sheet = new ProductImportSheet($this->tenant->id);
        $rows = collect([collect(['sku' => 'import-quota-one']), collect(['sku' => 'import-quota-two'])]);

        $sheet->collection($rows);
        $sheet->collection($rows);

        self::assertSame([], $sheet->rowErrors);
        self::assertSame(2, Product::query()->whereIn('sku', ['import-quota-one', 'import-quota-two'])->count());
    }

    public function test_import_corrections_follow_the_readers_language_without_rewriting_the_journal(): void
    {
        $repository = app(ProductImportRepository::class);
        $journal = $repository->open(ProductReviewContext::authenticated(), 'private/synthetic-import.csv');
        $english = __('product::app.review.errors.import_held', [], 'en');
        $arabic = __('product::app.review.errors.import_enum', [], 'ar');
        $repository->row($journal, 2, ['status' => [$english], 'type' => [$arabic], 'row' => ['Unrecognized retained detail']]);
        app()->setLocale('ar');
        $result = app(ProductImportServiceInterface::class)->result($journal->id);
        self::assertSame(__('product::app.review.errors.import_held'), $result['errors'][0]['message']);
        self::assertSame($arabic, $result['errors'][1]['message']);
        self::assertSame('Unrecognized retained detail', $result['errors'][2]['message']);
        app()->setLocale('en');
        $result = app(ProductImportServiceInterface::class)->result($journal->id);
        self::assertSame($english, $result['errors'][0]['message']);
        self::assertSame(__('product::app.review.errors.import_enum'), $result['errors'][1]['message']);
        $this->assertDatabaseHas('import_row_errors', ['import_job_id' => $journal->id, 'field' => 'status', 'message' => $english]);
        $this->assertDatabaseHas('import_row_errors', ['import_job_id' => $journal->id, 'field' => 'type', 'message' => $arabic]);
    }

    public function test_import_cannot_change_published_content_without_publisher_permission(): void
    {
        $this->reviews->approve($this->product->id, $this->command('Approved this simple catalog identity for publication.'));
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 2, 'permissions' => ['catalog.products.import', 'catalog.products.show']]);
        $this->asPublisher(TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]));
        $sheet = new ProductImportSheet($this->tenant->id);
        $sheet->collection(collect([collect(['sku' => $this->product->sku, 'type' => 2, 'status' => 2])]));
        self::assertSame(1, $this->product->fresh()->type->value);
        self::assertSame(ProductStatus::ACTIVE, $this->product->fresh()->status);
        self::assertArrayHasKey('permission', $sheet->rowErrors[2]);
        self::assertSame(1, ProductReviewEvent::count());
    }

    public function test_import_worker_rechecks_revoked_actor_permission_without_a_web_login(): void
    {
        $repository = app(ProductImportRepository::class);
        $journal = $repository->open(ProductReviewContext::authenticated(), 'private/synthetic-import.csv');
        $this->publisher->role->update(['permission_type' => 2, 'permissions' => ['catalog.products.show']]);
        auth('tenant-api')->forgetUser();
        try {
            app(ProductImportServiceInterface::class)->run($journal->id, $this->tenant->id);
            self::fail('Revoked import authority must stop the worker before reading a staged file.');
        } catch (AuthorizationException) {
            self::assertSame('failed', $journal->fresh()->status);
            self::assertSame(0, $journal->fresh()->processed_rows);
        }
    }

    public function test_platform_publisher_can_review_with_an_explicit_platform_receipt(): void
    {
        $role = Role::create(['permission_type' => 1]);
        $admin = Admin::factory()->create(['role_id' => $role->id, 'is_active' => 1, 'blocked' => 0]);
        app(TenantContextInterface::class)->end();
        $this->withToken(auth('admin-api')->login($admin));
        $state = $this->getJson("/api/admin/v1/product/products/{$this->product->id}/review")->assertOk()->json('data');
        $this->postJson("/api/admin/v1/product/products/{$this->product->id}/publish", [
            'idempotency_key' => (string) Str::uuid(), 'expected_revision' => $state['revision'], 'content_fingerprint' => $state['content_fingerprint'],
            'message' => 'Platform publisher inspected this store-specific catalog offer.',
        ])->assertOk()->assertJsonPath('data.receipt.actor_type', 1)->assertJsonPath('data.receipt.actor_id', $admin->id);
    }

    public function test_customer_jwt_never_grants_access_to_review_or_publication(): void
    {
        $customer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        auth('tenant-api')->forgetUser();
        $this->withToken(auth('user-api')->login($customer));
        $this->getJson("/api/tenant/v1/product/products/{$this->product->id}/review")->assertUnauthorized();
        $this->postJson("/api/admin/v1/product/products/{$this->product->id}/publish", [])->assertUnauthorized();
    }

    public function test_import_result_is_not_visible_to_another_store(): void
    {
        $journal = app(ProductImportRepository::class)->open(ProductReviewContext::authenticated(), 'private/synthetic-import.csv');
        $other = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $other->id, 'permission_type' => 1]);
        $otherActor = TenantAdmin::factory()->create(['tenant_id' => $other->id, 'role_id' => $role->id]);
        $this->withToken(auth('tenant-api')->login($otherActor));
        $this->getJson("/api/tenant/v1/product/products/imports/{$journal->id}")->assertNotFound();
    }

    public function test_review_migration_reverses_and_reapplies_without_recreating_products(): void
    {
        $migration = require module_path('Product', 'Database/migrations/2026_11_18_080000_create_product_review_events_table.php');
        $migration->down();
        self::assertFalse(Schema::hasTable('product_review_events'));
        self::assertFalse(Schema::hasColumn('products', 'review_revision'));
        self::assertTrue(Product::whereKey($this->product->id)->exists());
        $migration->up();
        self::assertTrue(Schema::hasTable('product_review_events'));
        self::assertSame(1, $this->product->fresh()->review_revision);
    }

    public function test_same_global_vendor_cannot_read_review_receipts_from_another_workspace(): void
    {
        $this->asSeller();
        $this->reviews->submit($this->product->id, $this->command());
        $other = Tenant::factory()->create();
        TenantVendor::create(['tenant_id' => $other->id, 'vendor_id' => $this->seller->vendor_id, 'status' => 2]);
        app(TenantContextInterface::class)->end();
        app(TenantContextInterface::class)->initialize($other, Surface::VENDOR_ADMIN, Origin::UNIT_OF_WORK);
        $this->expectException(ModelNotFoundException::class);
        $this->reviews->events($this->product->id);
    }

    public function test_empty_reason_is_rejected_without_creating_an_approval(): void
    {
        $command = $this->command('          ');
        try {
            $this->reviews->approve($this->product->id, $command);
            self::fail('Whitespace cannot explain a review decision.');
        } catch (ValidationException $error) {
            self::assertArrayHasKey('message', $error->errors());
            self::assertSame(0, ProductReviewEvent::count());
            self::assertSame(ProductStatus::DRAFT, $this->product->fresh()->status);
        }
    }

    public function test_csv_import_runs_with_captured_identity_and_completed_retry_does_not_repeat_rows(): void
    {
        Storage::fake('s3');
        $path = 'product-imports/synthetic-review.csv';
        Storage::disk('s3')->put($path, "sku,type,status,is_featured\nQUEUED-SYNTHETIC-DRAFT,1,1,0\n");
        $repository = app(ProductImportRepository::class);
        $journal = $repository->open(ProductReviewContext::authenticated(), $path);
        auth('tenant-api')->forgetUser();
        $imports = app(ProductImportServiceInterface::class);
        $imports->run($journal->id, $this->tenant->id);
        self::assertSame('completed', $journal->fresh()->status);
        self::assertSame(1, $journal->fresh()->processed_rows);
        self::assertSame(0, $journal->fresh()->error_count);
        Storage::disk('s3')->assertMissing($path);
        $imports->run($journal->id, $this->tenant->id);
        self::assertSame(1, Product::where('tenant_id', $this->tenant->id)->where('sku', 'QUEUED-SYNTHETIC-DRAFT')->count());
        self::assertSame(0, ProductReviewEvent::count());
    }

    public function test_http_update_only_actor_cannot_change_live_catalog_content(): void
    {
        $this->reviews->approve($this->product->id, $this->command('Published after inspecting this current catalog information.'));
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 2, 'permissions' => ['catalog.products.update', 'catalog.products.show']]);
        $writer = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->withToken(auth('tenant-api')->login($writer));
        $sku = $this->product->sku;
        $this->putJson("/api/tenant/v1/product/products/{$this->product->id}", ['sku' => 'NOT-REVIEWED-PUBLIC-SKU'])->assertForbidden();
        self::assertSame($sku, $this->product->fresh()->sku);
        self::assertSame(1, ProductReviewEvent::count());
    }

    public function test_live_form_with_unchanged_catalog_identity_and_new_display_order_keeps_review(): void
    {
        $approved = $this->reviews->approve($this->product->id, $this->command('The current catalog identity was inspected and approved.'));
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 2, 'permissions' => ['catalog.products.update', 'catalog.products.show']]);
        $this->asPublisher(TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]));
        app(ProductServiceInterface::class)->updateOne(['sku' => $this->product->sku, 'sort_order' => 12], $this->product->id);
        self::assertSame(12, $this->product->fresh()->sort_order);
        self::assertSame($approved['revision'], $this->product->fresh()->review_revision);
        self::assertSame(ProductStatus::ACTIVE, $this->product->fresh()->status);
    }

    public function test_material_gallery_removal_invalidates_a_published_vendor_review(): void
    {
        $imageId = DB::table('product_images')->insertGetId(['product_id' => $this->product->id, 'path' => 'synthetic/gallery.jpg',
            'sort_order' => 0, 'is_primary' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->reviews->approve($this->product->id, $this->command('Inspected this gallery and the matching catalog information.'));
        $this->asSeller();
        app(ProductMediaServiceInterface::class)->delete($this->product->id, $imageId);
        self::assertSame(ProductStatus::DRAFT, $this->product->fresh()->status);
        self::assertSame(ProductReviewAction::INVALIDATED->value, $this->reviews->state($this->product->id)['latest_event']['action']);
        self::assertDatabaseMissing('product_images', ['id' => $imageId]);
    }

    public function test_new_public_identity_rechecks_readiness_without_recording_a_false_approval(): void
    {
        $this->reviews->approve($this->product->id, $this->command('Reviewed this original public catalog identity.'));
        app()->instance(VendorPublicationRequirementsInterface::class, new class implements VendorPublicationRequirementsInterface
        {
            public function assertEligible(Product $product): void
            {
                throw ValidationException::withMessages(['status' => 'Synthetic policy evidence is required before a new public identity.']);
            }
        });
        $before = $this->product->sku;
        try {
            app(ProductServiceInterface::class)->updateOne(['sku' => 'NEW-UNREADY-PUBLIC-IDENTITY'], $this->product->id);
            self::fail('New identity retained as live must pass current readiness.');
        } catch (ValidationException) {
            self::assertSame($before, $this->product->fresh()->sku);
            self::assertSame(1, ProductReviewEvent::count());
        }
        $this->asSeller();
        app(ProductServiceInterface::class)->updateOne(['sku' => 'NEW-VENDOR-DRAFT-IDENTITY'], $this->product->id);
        self::assertSame(ProductStatus::DRAFT, $this->product->fresh()->status);
        self::assertSame(2, ProductReviewEvent::count());
    }

    public function test_import_failure_hook_uses_captured_store_and_does_not_overwrite_completed_receipts(): void
    {
        $repository = app(ProductImportRepository::class);
        $journal = $repository->open(ProductReviewContext::authenticated(), 'private/synthetic-import.csv');
        $other = Tenant::factory()->create();
        app(TenantContextInterface::class)->end();
        (new ImportProductsJob($journal->id, $other->id))->failed(new \RuntimeException('Synthetic interrupted worker'));
        self::assertSame(ImportJobStatus::QUEUED->value, DB::table('import_jobs')->where('id', $journal->id)->value('status'));
        (new ImportProductsJob($journal->id, $this->tenant->id))->failed(new \RuntimeException('Synthetic interrupted worker'));
        self::assertSame(ImportJobStatus::FAILED->value, DB::table('import_jobs')->where('id', $journal->id)->value('status'));
        DB::table('import_jobs')->where('id', $journal->id)->update(['status' => ImportJobStatus::COMPLETED->value]);
        (new ImportProductsJob($journal->id, $this->tenant->id))->failed(new \RuntimeException('Delayed failure notification'));
        self::assertSame(ImportJobStatus::COMPLETED->value, DB::table('import_jobs')->where('id', $journal->id)->value('status'));
    }

    public function test_operational_correction_queue_uses_actual_receipts_and_excludes_inactive_or_unreviewed_drafts(): void
    {
        Product::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->seller->vendor_id, 'status' => ProductStatus::INACTIVE]);
        Product::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->seller->vendor_id, 'status' => ProductStatus::DRAFT]);
        $legacy = Product::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->seller->vendor_id, 'status' => ProductStatus::UNDER_REVIEW]);
        $this->asSeller();
        $this->reviews->submit($this->product->id, $this->command());
        $this->asPublisher();
        $this->reviews->reject($this->product->id, $this->command('Correct the synthetic catalog information before resubmitting.'));
        $url = '/api/vendor/v1/marketplace-operations/queues/';
        $this->asSeller();
        $this->withToken(auth('vendor-api')->login($this->seller))->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->getJson($url.'publication-corrections')->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.review_action', ProductReviewAction::REJECTED->value)
            ->assertJsonMissingPath('data.items.0.message')->assertJsonMissingPath('data.items.0.snapshot')->assertJsonMissingPath('data.items.0.actor_id');
        $this->asSeller();
        app(ProductServiceInterface::class)->updateOne(['sku' => 'CORRECTED-QUEUE-OFFER'], $this->product->id);
        $this->getJson($url.'publication-corrections')->assertOk()->assertJsonPath('data.items.0.review_action', ProductReviewAction::INVALIDATED->value);
        $this->asSeller();
        $this->reviews->submit($this->product->id, $this->command());
        $this->getJson($url.'publication-corrections')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $items = $this->getJson($url.'offers-under-review')->assertOk()->assertJsonPath('data.pagination.total', 2)->json('data.items');
        $byId = collect($items)->keyBy('source_id');
        self::assertSame(ProductReviewAction::SUBMITTED->value, $byId[$this->product->id]['review_action']);
        self::assertNull($byId[$legacy->id]['review_action']);
    }

    public function test_late_import_authorization_failure_cannot_overwrite_another_delivery_completion(): void
    {
        $repository = app(ProductImportRepository::class);
        $journal = $repository->open(ProductReviewContext::authenticated(), 'private/synthetic-import.csv');
        $reviews = $this->createMock(ProductReviewServiceInterface::class);
        $reviews->method('withImportContext')->willReturnCallback(function () use ($journal): void {
            DB::table('import_jobs')->where('id', $journal->id)->update(['status' => ImportJobStatus::COMPLETED->value]);
            throw new AuthorizationException;
        });
        try {
            (new ProductImportService($repository, $reviews))->run($journal->id, $this->tenant->id);
            self::fail('The stale worker must stop after authorization fails.');
        } catch (AuthorizationException) {
            self::assertSame('completed', $journal->fresh()->status);
        }
    }

    public function test_partial_import_preserves_existing_fields_and_does_not_require_a_new_review_for_merchandising(): void
    {
        $this->product->update(['status' => ProductStatus::ACTIVE, 'type' => ProductType::VARIABLE, 'is_featured' => 1]);
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 2, 'permissions' => ['catalog.products.import']]);
        $this->asPublisher(TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]));
        $sheet = new ProductImportSheet($this->tenant->id);
        $sheet->collection(collect([collect(['sku' => $this->product->sku])]));
        self::assertSame([], $sheet->rowErrors);
        self::assertSame(ProductStatus::ACTIVE, $this->product->fresh()->status);
        self::assertSame(ProductType::VARIABLE, $this->product->fresh()->type);
        self::assertTrue($this->product->fresh()->is_featured);
        $sheet->collection(collect([collect(['sku' => $this->product->sku, 'is_featured' => 0])]));
        self::assertSame([], $sheet->rowErrors);
        self::assertFalse($this->product->fresh()->is_featured);
        self::assertSame(ProductStatus::ACTIVE, $this->product->fresh()->status);
        self::assertSame(0, ProductReviewEvent::count());
    }

    public function test_import_does_not_truncate_fractional_types_or_states_to_valid_enum_values(): void
    {
        $sheet = new ProductImportSheet($this->tenant->id);
        $sheet->collection(collect([
            collect(['sku' => $this->product->sku, 'type' => '1.5', 'status' => 1]),
            collect(['sku' => $this->product->sku, 'type' => 1, 'status' => '2.7']),
        ]));
        self::assertArrayHasKey('type', $sheet->rowErrors[2]);
        self::assertArrayHasKey('status', $sheet->rowErrors[3]);
        self::assertSame(ProductStatus::DRAFT, $this->product->fresh()->status);
        self::assertSame(0, ProductReviewEvent::count());
    }

    public function test_http_import_captures_staff_identity_and_returns_a_private_safe_progress_reference(): void
    {
        Storage::fake('s3');
        Bus::fake([ImportProductsJob::class]);
        $this->withToken(auth('tenant-api')->login($this->publisher));
        $file = UploadedFile::fake()->createWithContent('synthetic.csv', "sku,type,status,is_featured\nSYNTHETIC-HTTP-IMPORT,1,1,0\n");
        $response = $this->post('/api/tenant/v1/product/products/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonMissingPath('data.file')->assertJsonMissingPath('data.file_path');
        $id = $response->json('data.import_id');
        self::assertIsInt($id);
        $this->assertDatabaseHas('import_jobs', ['id' => $id, 'tenant_id' => $this->tenant->id, 'actor_id' => $this->publisher->id, 'actor_type' => TenantAdmin::class]);
        Bus::assertDispatched(ImportProductsJob::class, fn ($job) => $job->importId === $id && $job->tenantId === $this->tenant->id);
    }
}
