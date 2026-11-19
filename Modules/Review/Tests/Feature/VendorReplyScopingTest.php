<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Exceptions\ReviewValidationException;
use Modules\Review\App\Models\Review;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * REQ-071-004 — a Vendor Admin can reply exactly once per review on their own
 * products; a cross-vendor attempt resolves to null (the controller's 404
 * path), never a 403. US4.
 */
final class VendorReplyScopingTest extends TestCase
{
    use RefreshDatabase;

    public function test_find_for_vendor_returns_null_for_another_vendors_review(): void
    {
        $tenant = Tenant::factory()->create();
        $ownVendorId = 1;
        $otherVendorId = 2;

        // A product owned by the OTHER vendor.
        \DB::table('products')->insert([
            'tenant_id' => $tenant->id, 'vendor_id' => $otherVendorId, 'type' => 1, 'status' => 1,
            'sku' => 'OTHER-'.uniqid(), 'slug' => 'other-'.uniqid(), 'is_featured' => 0, 'sort_order' => 0,
        ]);
        $productId = (int) \DB::table('products')->where('tenant_id', $tenant->id)->first()->id;

        $review = Review::create([
            'tenant_id' => $tenant->id, 'product_id' => $productId, 'user_id' => 301, 'rating' => 4,
            'status' => ReviewStatus::APPROVED->value, 'is_verified_purchase' => 1, 'helpful_count' => 0,
        ]);

        $service = app(ReviewServiceInterface::class);

        // The OWN vendor's lookup for a review on the OTHER vendor's product
        // must miss — this null is what the controller turns into a 404 (not 403).
        $miss = $service->findForVendor($ownVendorId, (int) $tenant->id, (int) $review->id);
        $this->assertNull($miss);
    }

    public function test_a_second_vendor_reply_on_the_same_review_is_rejected(): void
    {
        $tenant = Tenant::factory()->create();
        $vendor = Vendor::factory()->create(['is_active' => 1]);
        $vendorId = (int) $vendor->id;
        TenantVendor::create(['tenant_id' => $tenant->id, 'vendor_id' => $vendorId,
            'status' => TenantVendorStatus::APPROVED]);

        \DB::table('products')->insert([
            'tenant_id' => $tenant->id, 'vendor_id' => $vendorId, 'type' => 1, 'status' => 1,
            'sku' => 'OWN-'.uniqid(), 'slug' => 'own-'.uniqid(), 'is_featured' => 0, 'sort_order' => 0,
        ]);
        $productId = (int) \DB::table('products')->where('tenant_id', $tenant->id)->first()->id;

        $review = Review::create([
            'tenant_id' => $tenant->id, 'product_id' => $productId, 'user_id' => 302, 'rating' => 4,
            'status' => ReviewStatus::APPROVED->value, 'is_verified_purchase' => 1, 'helpful_count' => 0,
        ]);

        $service = app(ReviewServiceInterface::class);
        $vendorAdmin = new class
        {
            public function getKey(): int
            {
                return 1;
            }

            public function getMorphClass(): string
            {
                return 'Modules\\VendorAdmin\\App\\Models\\VendorAdmin';
            }
        };

        $service->respond($review->fresh(), 'Thanks for the review!', $vendorAdmin, $vendorId, (int) $tenant->id);

        $this->expectException(ReviewValidationException::class);

        $service->respond($review->fresh(), 'Replying again', $vendorAdmin, $vendorId, (int) $tenant->id);
    }
}
