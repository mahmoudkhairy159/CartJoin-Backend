<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Currency\App\Models\Currency;
use Modules\Product\App\Enums\ProductReviewAction;
use Modules\Product\App\Enums\ProductReviewActorType;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Enums\SellerApplicationStatus;
use Modules\Vendor\App\Enums\TenantVendorActorType;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

final class SellerCatalogJourneyTest extends TestCase
{
    use RefreshDatabase;

    private const APPLICATIONS = '/api/platform/v1/seller-applications';

    private const WORKSPACES = '/api/vendor/v1/tenant-workspaces';

    private const VENDOR_PRODUCTS = '/api/vendor/v1/product/products';

    private const TENANT_PRODUCTS = '/api/tenant/v1/product/products';

    private const STOREFRONT = '/api/user/v1/product/products';

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array', 'mail.mailers.array.transport' => 'array']);
        Http::preventStrayRequests();
        Notification::fake();
        Queue::fake();
        foreach (array_keys(config('filesystems.disks')) as $disk) {
            Storage::fake($disk);
        }
    }

    public function test_verified_seller_joins_two_marketplaces_and_each_controls_its_own_public_catalog(): void
    {
        $reviewer = Admin::factory()->withPermissions(['vendors.create', 'tenant-vendors.create'])->create();
        $seller = $this->registerSeller($reviewer);
        $first = $this->marketplacePublisher();
        $second = $this->marketplacePublisher();
        $this->assumeRole($reviewer, 'admin-api');
        $this->invite($seller, $first);
        $this->invite($seller, $second);

        $this->assumeRole($seller, 'vendor-api');
        $this->getJson(self::WORKSPACES)->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson(self::VENDOR_PRODUCTS, $this->workspace($first))->assertNotFound();

        $secondLink = $this->pendingLink($seller, $second);
        $firstLink = $this->pendingLink($seller, $first);
        $this->assumeRole($first, 'tenant-api');
        $this->postJson("/api/tenant/v1/tenant-vendors/{$secondLink}/approve")->assertNotFound();
        $this->approve($firstLink, $first);
        $this->assumeRole($seller, 'vendor-api');
        $this->getJson(self::WORKSPACES)->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.tenant.id', $first->tenant_id);
        $this->getJson(self::VENDOR_PRODUCTS, $this->workspace($second))->assertNotFound();
        $this->postJson(self::VENDOR_PRODUCTS, [
            'type' => ProductType::SIMPLE->value, 'sku' => 'PENDING',
            'en' => ['name' => 'Pending offer'], 'ar' => ['name' => 'عرض قيد الانتظار'],
        ], $this->workspace($second))->assertNotFound();
        $this->assertDatabaseMissing('products', ['sku' => 'PENDING']);

        $this->approve($secondLink, $second);
        $this->assumeRole($seller, 'vendor-api');
        $workspaces = $this->getJson(self::WORKSPACES)->assertOk()->assertJsonCount(2, 'data.data');
        self::assertEqualsCanonicalizing([$first->tenant_id, $second->tenant_id], $workspaces->json('data.data.*.tenant.id'));

        $customer = User::factory()->create(['tenant_id' => $first->tenant_id]);
        $bag = $this->publishOffer($seller, $first, $second, $customer, 'Trail Bag', 'حقيبة رحلات', '34.50');
        $cup = $this->publishOffer($seller, $second, $first, $customer, 'Travel Cup', 'كوب سفر', '12.25');
        $this->assumeRole($customer, 'user-api');
        $this->assertCatalog($first, $bag, 'trail-bag', '34.50');
        $this->assertCatalog($second, $cup, 'travel-cup', '12.25');
        $this->getJson(self::STOREFRONT.'/trail-bag', $this->workspace($second))->assertNotFound();
        $this->getJson(self::STOREFRONT.'/travel-cup', $this->workspace($first))->assertNotFound();

        $this->checkPlacement($seller, $first, $second, $firstLink, $bag, $cup);

        $this->assumeRole($first, 'tenant-api');
        $this->postJson("/api/tenant/v1/tenant-vendors/{$firstLink}/suspend")->assertOk();
        $this->assertDatabaseHas('tenant_vendors', ['id' => $firstLink, 'status' => TenantVendorStatus::SUSPENDED->value]);
        $this->assertDatabaseHas('tenant_vendors', ['id' => $secondLink, 'status' => TenantVendorStatus::APPROVED->value]);
        $this->assumeRole($seller, 'vendor-api');
        $this->getJson(self::VENDOR_PRODUCTS, $this->workspace($first))->assertNotFound();
        $this->getJson('/api/vendor/v1/vendors/me/commerce', $this->workspace($first))->assertNotFound();
        $this->getJson(self::WORKSPACES)->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.tenant.id', $second->tenant_id);
        $this->assumeRole($customer, 'user-api');
        $this->getJson(self::STOREFRONT, $this->workspace($first))->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson(self::STOREFRONT.'/trail-bag', $this->workspace($first))->assertNotFound();
        $this->assertCatalog($second, $cup, 'travel-cup', '12.25');
        Http::assertNothingSent();
    }

    private function checkPlacement(
        VendorAdmin $seller, TenantAdmin $first, TenantAdmin $second, int $linkId, int $bag, int $cup,
    ): void {
        $this->assumeRole($first, 'tenant-api');
        $currencyId = Currency::factory()->create()->id;
        DB::table('tenant_settings')->where('tenant_id', $first->tenant_id)->update(['currency_id' => $currencyId]);
        $url = "/api/tenant/v1/tenant-vendors/{$linkId}/placements";
        $dates = [
            'amount' => '10.00', 'starts_at' => now()->addHour()->toIso8601String(),
            'ends_at' => now()->addDay()->toIso8601String(),
        ];
        $this->postJson($url, ['product_id' => $cup] + $dates)->assertNotFound();
        $id = $this->postJson($url, ['product_id' => $bag] + $dates)->assertCreated()->json('data.id');
        $this->assertDatabaseHas('seller_placements', [
            'id' => $id, 'tenant_id' => $first->tenant_id, 'vendor_id' => $seller->vendor_id,
            'product_id' => $bag, 'currency_id' => $currencyId, 'created_by' => $first->id,
        ]);
        $this->postJson($url, ['product_id' => $bag] + $dates)
            ->assertUnprocessable()->assertJsonValidationErrors('starts_at');

        $this->assumeRole($seller, 'vendor-api');
        $commerce = '/api/vendor/v1/vendors/me/commerce';
        $this->getJson($commerce, $this->workspace($first))->assertOk()
            ->assertJsonPath('data.placements.records.0.product_id', $bag)
            ->assertJsonPath('data.placements.last_page', 1)->assertJsonPath('data.fulfillment.branches', [])
            ->assertJsonMissingPath('data.placements.records.0.created_by');
        $this->getJson($commerce, $this->workspace($second))->assertOk()->assertJsonCount(0, 'data.placements.records');
    }

    private function registerSeller(Admin $reviewer): VendorAdmin
    {
        $email = 'seller@example.test';
        $this->postJson(self::APPLICATIONS, [
            'email' => $email, 'phone' => '+12025550198', 'owner_name' => 'Vendor Owner',
            'name_en' => 'River shop', 'name_ar' => 'متجر النهر',
        ])->assertAccepted();
        $this->assertDatabaseHas('seller_applications', [
            'email' => $email, 'status' => SellerApplicationStatus::VerificationRequired->value,
        ]);

        // Mail::raw writes to the in-memory transport. Use the same proof as the applicant.
        $mail = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        self::assertSame($email, $mail->getTo()[0]->getAddress());
        self::assertSame(1, preg_match('/\b[A-Za-z0-9]{48}\b/', $mail->getTextBody(), $match));
        $password = 'Ready2Sell!'.Str::random(14);
        $this->postJson(self::APPLICATIONS.'/verify', [
            'email' => $email, 'code' => $match[0], 'password' => $password, 'password_confirmation' => $password,
        ])->assertOk();
        $this->assertDatabaseHas('seller_applications', [
            'email' => $email, 'status' => SellerApplicationStatus::Pending->value, 'challenge_hash' => null,
        ]);
        $this->assertDatabaseMissing('vendors', ['email' => $email]);

        $this->assumeRole($reviewer, 'admin-api');
        $reference = $this->getJson('/api/admin/v1/seller-applications')->assertOk()
            ->assertJsonPath('data.records.0.email', $email)->json('data.records.0.reference');
        $this->postJson("/api/admin/v1/seller-applications/{$reference}/review", ['approve' => true])->assertOk();
        $owner = VendorAdmin::where('email', $email)->sole();
        self::assertTrue((bool) $owner->is_owner);
        $this->assertDatabaseHas('seller_applications', [
            'reference' => $reference, 'status' => SellerApplicationStatus::Approved->value,
            'vendor_id' => $owner->vendor_id, 'reviewed_by' => $reviewer->id, 'password_hash' => null,
        ]);
        Auth::forgetGuards();
        $login = $this->postJson('/api/vendor/v1/auth/login', ['identity' => $email, 'password' => $password])
            ->assertOk()->assertJsonPath('data.vendor_admin.id', $owner->id);
        Auth::forgetGuards();
        $this->getJson(self::WORKSPACES, ['Authorization' => 'Bearer '.$login->json('data.token')])
            ->assertOk()->assertJsonCount(0, 'data.data');

        return $owner;
    }

    private function marketplacePublisher(): TenantAdmin
    {
        $tenant = Tenant::factory()->create();
        DB::table('tenant_settings')->where('tenant_id', $tenant->id)->update(['vendor_marketplace_enabled' => 1]);
        $role = TenantRole::create([
            'tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['tenant-vendors.show', 'tenant-vendors.approve', 'tenant-vendors.suspend', 'catalog.products.show',
                'tenant-vendors.placements-manage', 'catalog.products.update', 'catalog.products.publish'],
        ]);

        return TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
    }

    private function invite(VendorAdmin $seller, TenantAdmin $publisher): void
    {
        $scope = ['tenant_id' => $publisher->tenant_id, 'vendor_id' => $seller->vendor_id];
        $this->postJson('/api/admin/v1/tenant-vendors', $scope)->assertCreated();
        $this->assertDatabaseHas('tenant_vendors', $scope + ['status' => TenantVendorStatus::PENDING->value]);
    }

    private function pendingLink(VendorAdmin $seller, TenantAdmin $publisher): int
    {
        $this->assumeRole($publisher, 'tenant-api');

        return $this->getJson('/api/tenant/v1/tenant-vendors')->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.tenant_id', $publisher->tenant_id)
            ->assertJsonPath('data.data.0.vendor_id', $seller->vendor_id)
            ->assertJsonPath('data.data.0.status', TenantVendorStatus::PENDING->value)
            ->json('data.data.0.id');
    }

    private function approve(int $id, TenantAdmin $publisher): void
    {
        $this->assumeRole($publisher, 'tenant-api');
        $this->postJson("/api/tenant/v1/tenant-vendors/{$id}/approve")->assertOk();
        $this->assertDatabaseHas('tenant_vendors', [
            'id' => $id, 'tenant_id' => $publisher->tenant_id, 'status' => TenantVendorStatus::APPROVED->value,
            'first_approved_by_id' => $publisher->id, 'first_approved_by_type' => TenantVendorActorType::TENANT_ADMIN->value,
        ]);
    }

    private function publishOffer(
        VendorAdmin $seller, TenantAdmin $publisher, TenantAdmin $other, User $customer,
        string $name, string $arabicName, string $price,
    ): int {
        $slug = Str::slug($name);
        $headers = $this->workspace($publisher);
        $this->assumeRole($seller, 'vendor-api');
        $draft = [
            'type' => ProductType::SIMPLE->value, 'sku' => strtoupper($slug),
            'en' => ['name' => $name], 'ar' => ['name' => $arabicName],
        ];
        $this->postJson(self::VENDOR_PRODUCTS, $draft + ['status' => ProductStatus::ACTIVE->value], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->postJson(self::VENDOR_PRODUCTS, $draft, $headers)->assertCreated();
        $id = $this->getJson(self::VENDOR_PRODUCTS, $headers)->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.name', $name)->json('data.data.0.id');
        $scope = ['tenant_id' => $publisher->tenant_id, 'vendor_id' => $seller->vendor_id];
        $this->assertDatabaseHas('products', $scope + ['id' => $id, 'status' => ProductStatus::DRAFT->value]);
        $sellerUrl = self::VENDOR_PRODUCTS.'/'.$id;
        $this->getJson($sellerUrl, $this->workspace($other))->assertNotFound();
        $this->getJson($sellerUrl.'/review', $this->workspace($other))->assertNotFound();

        // The simple product observer creates an unpriced variant. Tenant staff set its sale price.
        $this->assumeRole($publisher, 'tenant-api');
        $tenantUrl = self::TENANT_PRODUCTS.'/'.$id;
        $variantId = $this->getJson($tenantUrl.'/variants')->assertOk()->assertJsonCount(1, 'data.data')
            ->json('data.data.0.id');
        $this->putJson($tenantUrl.'/variants/'.$variantId, ['price' => $price, 'cost_price' => '3.50', 'is_active' => 1])
            ->assertOk()->assertJsonPath('data.id', $variantId);
        $this->assertDatabaseHas('product_variants', [
            'id' => $variantId, 'product_id' => $id, 'tenant_id' => $publisher->tenant_id,
            'price' => $price, 'cost_price' => '3.50', 'is_active' => 1,
        ]);
        $this->assumeRole($seller, 'vendor-api');
        $state = $this->getJson($sellerUrl.'/review', $headers)->assertOk()
            ->assertJsonPath('data.can_submit', true)->assertJsonPath('data.can_approve', false)->json('data');
        $submission = $this->command($state, 'Please review this new listing.');
        $this->postJson($sellerUrl.'/submit-for-review', $submission, $headers)
            ->assertOk()->assertJsonPath('data.status', ProductStatus::UNDER_REVIEW->value);
        $this->assertDatabaseHas('product_review_events', $scope + [
            'product_id' => $id, 'actor_id' => $seller->id, 'actor_type' => ProductReviewActorType::VENDOR->value,
            'action' => ProductReviewAction::SUBMITTED->value,
        ]);

        $this->assumeRole($customer, 'user-api');
        $this->getJson(self::STOREFRONT, $headers)->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson(self::STOREFRONT.'/'.$slug, $headers)->assertNotFound();
        $this->assumeRole($publisher, 'tenant-api');
        $state = $this->getJson($tenantUrl.'/review')->assertOk()->assertJsonPath('data.can_approve', true)->json('data');
        $approval = $this->command($state, 'Listing and variant price checked.');
        $this->assumeRole($other, 'tenant-api');
        $this->postJson($tenantUrl.'/publish', $approval)->assertNotFound();
        $this->assumeRole($publisher, 'tenant-api');
        $this->postJson($tenantUrl.'/publish', $approval)->assertOk()
            ->assertJsonPath('data.status', ProductStatus::ACTIVE->value)->assertJsonPath('data.replayed', false);
        $this->postJson($tenantUrl.'/publish', $approval)->assertOk()->assertJsonPath('data.replayed', true);
        $this->assertDatabaseHas('products', $scope + ['id' => $id, 'status' => ProductStatus::ACTIVE->value]);
        $this->assertDatabaseHas('product_review_events', $scope + [
            'product_id' => $id, 'actor_id' => $publisher->id, 'actor_type' => ProductReviewActorType::TENANT->value,
            'action' => ProductReviewAction::APPROVED->value,
        ]);
        self::assertSame(1, DB::table('product_review_events')->where('product_id', $id)
            ->where('action', ProductReviewAction::APPROVED->value)->count());

        return $id;
    }

    private function command(array $state, string $message): array
    {
        return [
            'idempotency_key' => (string) Str::uuid(), 'expected_revision' => $state['revision'],
            'content_fingerprint' => $state['content_fingerprint'], 'message' => $message,
        ];
    }

    private function assertCatalog(TenantAdmin $publisher, int $id, string $slug, string $price): void
    {
        $headers = $this->workspace($publisher);
        $this->getJson(self::STOREFRONT, $headers)->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $id)->assertJsonPath('data.data.0.slug', $slug)
            ->assertJsonPath('data.data.0.price_range.min', $price)
            ->assertJsonPath('data.data.0.variants.0.price', $price)->assertJsonMissingPath('data.data.0.variants.0.cost_price');
        $this->getJson(self::STOREFRONT.'/'.$slug, $headers)->assertOk()->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.price_range.max', $price)->assertJsonPath('data.variants.0.price', $price)
            ->assertJsonMissingPath('data.tenant_id')->assertJsonMissingPath('data.vendor_id')
            ->assertJsonMissingPath('data.status')->assertJsonMissingPath('data.variants.0.cost_price');
    }

    private function workspace(TenantAdmin $publisher): array
    {
        return ['X-Tenant-ID' => (string) $publisher->tenant_id, 'Accept-Language' => 'en'];
    }

    private function assumeRole(Admin|VendorAdmin|TenantAdmin|User $actor, string $guard): void
    {
        Auth::forgetGuards();
        $this->actingAs($actor, $guard);
    }
}
