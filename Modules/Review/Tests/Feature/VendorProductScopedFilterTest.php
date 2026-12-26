<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * `GET /api/vendor/v1/reviews?productId=<id>` and
 * `GET /api/vendor/v1/questions?productId=<id>` — the Reviews and Q&A tabs of
 * the vendor product detail page.
 *
 * `ReviewFilter::productId()` and `ProductQuestionFilter::productId()` already
 * existed; these cases pin that both are reachable through the vendor list
 * repositories, which apply `filter()` on an ALREADY vendor-scoped builder, so
 * a query string can only narrow the result set and never widen it.
 */
final class VendorProductScopedFilterTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Vendor $vendorA;

    private Vendor $vendorB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->vendorA = Vendor::factory()->create();
        $this->vendorB = Vendor::factory()->create();

        DB::table('tenant_vendors')->insert([
            ['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendorA->id, 'status' => TenantVendorStatus::APPROVED->value, 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendorB->id, 'status' => TenantVendorStatus::APPROVED->value, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function test_product_id_narrows_the_vendor_review_list(): void
    {
        $target = $this->product($this->vendorA->id);
        $other = $this->product($this->vendorA->id);
        $wanted = $this->review($target->id);
        $this->review($other->id);

        $ids = app(ReviewServiceInterface::class)
            ->listForVendor($this->vendorA->id, $this->tenant->id, ['productId' => $target->id])
            ->pluck('id')->all();

        $this->assertSame([$wanted], $ids);
    }

    public function test_vendor_review_and_question_endpoints_require_their_declared_permissions(): void
    {
        $role = VendorRole::create([
            'vendor_id' => $this->vendorA->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['reviews.show'],
        ]);
        $admin = VendorAdmin::create([
            'vendor_id' => $this->vendorA->id,
            'role_id' => $role->id,
            'name' => 'Review Reader',
            'email' => 'review-reader@example.test',
            'password' => 'ReviewReader!123',
            'is_active' => 1,
        ]);

        $this->actingAs($admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id);

        $this->getJson('/api/vendor/v1/reviews')->assertOk();
        $this->getJson('/api/vendor/v1/questions')->assertOk();
        $this->getJson('/api/vendor/v1/questions?search[]=bad&status=0&productId=-1&hasAnswer=4&page=0')
            ->assertUnprocessable()->assertJsonValidationErrors(['search', 'status', 'productId', 'hasAnswer', 'page']);
        $this->postJson('/api/vendor/v1/reviews/1/respond', ['body' => 'Thank you'])->assertForbidden();
        $this->postJson('/api/vendor/v1/questions/1/answer', ['answer' => 'Yes'])->assertForbidden();

        $role->update(['permissions' => []]);
        $admin->unsetRelation('role');
        $this->getJson('/api/vendor/v1/reviews')->assertForbidden();
        $this->getJson('/api/vendor/v1/questions')->assertForbidden();
    }

    public function test_review_product_id_cannot_reach_another_vendors_product(): void
    {
        $productB = $this->product($this->vendorB->id);
        $reviewB = $this->review($productB->id);

        // Vendor B genuinely sees it, so the empty result below is the scope
        // holding, not a broken fixture.
        $this->assertSame([$reviewB], app(ReviewServiceInterface::class)
            ->listForVendor($this->vendorB->id, $this->tenant->id, ['productId' => $productB->id])
            ->pluck('id')->all());

        $this->assertSame([], app(ReviewServiceInterface::class)
            ->listForVendor($this->vendorA->id, $this->tenant->id, ['productId' => $productB->id])
            ->pluck('id')->all());
    }

    public function test_vendor_question_search_excludes_buyer_contacts_and_preserves_product_and_answer_filters(): void
    {
        $product = $this->product($this->vendorA->id);
        $id = $this->question($product->id);
        $buyer = DB::table('product_questions')->where('id', $id)->value('user_id');
        DB::table('users')->where('id', $buyer)->update([
            'name' => 'PrivateBuyer', 'email' => 'private@example.test', 'phone' => '+201012345678',
        ]);
        DB::table('products')->where('id', $product->id)->update(['sku' => 'VisibleSku']);
        $reviews = app(ReviewServiceInterface::class);
        $list = fn (array $filters) => $reviews
            ->listQuestionsForVendor($this->vendorA->id, $this->tenant->id, $filters)->pluck('id')->all();

        foreach (['PrivateBuyer', 'private@example.test', '201012345678'] as $term) {
            self::assertSame([], $list(['search' => $term]), $term);
        }
        self::assertSame([$id], $list(['search' => 'Does it ship', 'productId' => $product->id, 'hasAnswer' => 0]));
        self::assertSame([$id], $list(['search' => 'VisibleSku', 'status' => 2]));
        self::assertSame([], $list(['hasAnswer' => 1]));
        self::assertSame([$id], $reviews->listQuestionsForTenant($this->tenant->id, ['search' => 'private@example.test'])->pluck('id')->all());
    }

    public function test_product_id_narrows_the_vendor_question_list(): void
    {
        $target = $this->product($this->vendorA->id);
        $other = $this->product($this->vendorA->id);
        $wanted = $this->question($target->id);
        $this->question($other->id);

        $ids = app(ReviewServiceInterface::class)
            ->listQuestionsForVendor($this->vendorA->id, $this->tenant->id, ['productId' => $target->id])
            ->pluck('id')->all();

        $this->assertSame([$wanted], $ids);
    }

    public function test_question_product_id_cannot_reach_another_vendors_product(): void
    {
        $productB = $this->product($this->vendorB->id);
        $questionB = $this->question($productB->id);

        $this->assertSame([$questionB], app(ReviewServiceInterface::class)
            ->listQuestionsForVendor($this->vendorB->id, $this->tenant->id, ['productId' => $productB->id])
            ->pluck('id')->all());

        $this->assertSame([], app(ReviewServiceInterface::class)
            ->listQuestionsForVendor($this->vendorA->id, $this->tenant->id, ['productId' => $productB->id])
            ->pluck('id')->all());
    }

    private function product(int $vendorId): Product
    {
        return Product::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $vendorId,
            'status' => ProductStatus::ACTIVE,
        ]);
    }

    private function review(int $productId): int
    {
        return DB::table('reviews')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'product_id' => $productId,
            'user_id' => User::factory()->create(['tenant_id' => $this->tenant->id])->id,
            'rating' => 5,
            'status' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function question(int $productId): int
    {
        return DB::table('product_questions')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'product_id' => $productId,
            'user_id' => User::factory()->create(['tenant_id' => $this->tenant->id])->id,
            'question' => 'Does it ship?',
            'status' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
