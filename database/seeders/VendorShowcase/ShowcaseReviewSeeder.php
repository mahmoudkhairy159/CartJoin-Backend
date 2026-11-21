<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Review\App\Enums\ProductQuestionStatus;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Models\ProductAnswer;
use Modules\Review\App\Models\ProductQuestion;
use Modules\Review\App\Models\ProductRatingSummary;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewResponse;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;

/**
 * Verified review + Q&A layer of the "vendor showcase" scenario (see
 * `ShowcaseCatalogSeeder` for the anchor tenant/vendor and
 * `ShowcaseOrderSeeder` for the orders). `ReviewSeeder`'s native convention
 * always seeds `order_item_id = null` / `is_verified_purchase = 0` (see that
 * class) — a real gap this fills — and `product_questions`/`product_answers`
 * have zero rows anywhere in the database (no seeder has ever touched them).
 *
 * For the one showcase product on the `delivered` order this seeds:
 *  - a verified-purchase `Review` (rating 5, APPROVED) tied to the real
 *    `order_item_id`;
 *  - a `ReviewResponse` from the vendor's owner admin
 *    (`vendor.owner@example.com`, looked up by email like
 *    `ShowcaseReturnSeeder` does for its tenant-admin actor);
 *  - the matching `product_rating_summaries` row (this is a showcase-only
 *    product, so — unless something else has reviewed it — this one review
 *    is the entire aggregate);
 *  - one `product_questions` row and its `product_answers` reply, again
 *    answered by the vendor owner.
 */
class ShowcaseReviewSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', ShowcaseCatalogSeeder::TENANT_CODE)->first();
        $vendor = Vendor::withoutGlobalScopes()
            ->where('slug', ShowcaseCatalogSeeder::VENDOR_SLUG)
            ->first();

        if (! $tenant || ! $vendor) {
            $this->command?->warn('ShowcaseReviewSeeder: anchor tenant/vendor not found.');

            return;
        }

        $order = Order::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('vendor_id', $vendor->id)
            ->where('order_number', 'like', 'SHOWCASE-%')
            ->where('status', OrderStatusCode::DELIVERED->value)
            ->orderBy('id')
            ->first();

        if ($order === null) {
            $this->command?->warn('ShowcaseReviewSeeder: run ShowcaseOrderSeeder first (no delivered showcase order found).');

            return;
        }

        $orderItem = OrderItem::withoutGlobalScopes()
            ->where('order_id', $order->id)
            ->where('sku', 'like', ShowcaseCatalogSeeder::SKU_PREFIX.'%')
            ->orderBy('id')
            ->first();

        if ($orderItem === null || $order->user_id === null) {
            $this->command?->warn('ShowcaseReviewSeeder: delivered showcase order has no showcase-owned item/user.');

            return;
        }

        $vendorOwner = VendorAdmin::query()
            ->where('vendor_id', $vendor->id)
            ->where('email', 'vendor.owner@example.com')
            ->first()
            ?? VendorAdmin::query()->where('vendor_id', $vendor->id)->where('is_owner', 1)->orderBy('id')->first();

        $now = $this->seedNow();
        $reviewedAt = ($order->created_at ?? $now)->copy()->addDays(3);

        $review = Review::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'product_id' => $orderItem->product_id,
                'user_id' => $order->user_id,
            ],
            [
                'order_item_id' => $orderItem->id,
                'rating' => 5,
                'title' => 'Great vendor-fulfilled product — exactly as described',
                'body' => "Bought this from {$vendor->slug} and it arrived on time in perfect condition. Build quality is excellent and matches the listing photos. Would order from this vendor again.",
                'status' => ReviewStatus::APPROVED,
                'is_verified_purchase' => 1,
                'helpful_count' => 6,
            ]
        );
        $review->timestamps = false;
        $review->forceFill(['created_at' => $reviewedAt, 'updated_at' => $reviewedAt])->saveQuietly();
        $review->timestamps = true;

        $response = null;
        if ($vendorOwner !== null) {
            $response = ReviewResponse::withoutGlobalScopes()->updateOrCreate(
                [
                    'review_id' => $review->id,
                    'tenant_id' => $tenant->id,
                ],
                [
                    'replier_id' => $vendorOwner->id,
                    'replier_type' => VendorAdmin::class,
                    'body' => 'Thank you so much for the kind review! We are glad it arrived quickly and as expected — we look forward to serving you again.',
                ]
            );
        }

        $summary = ProductRatingSummary::withoutGlobalScopes()->updateOrCreate(
            [
                'product_id' => $orderItem->product_id,
                'tenant_id' => $tenant->id,
            ],
            [
                'avg_rating' => '5.00',
                'review_count' => 1,
                'rating_1_count' => 0,
                'rating_2_count' => 0,
                'rating_3_count' => 0,
                'rating_4_count' => 0,
                'rating_5_count' => 1,
            ]
        );

        $question = ProductQuestion::withoutGlobalScopes()->firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'product_id' => $orderItem->product_id,
                'user_id' => $order->user_id,
                'question' => 'Does this come with a warranty, and how long is it?',
            ],
            [
                'status' => ProductQuestionStatus::PUBLISHED,
            ]
        );

        $answer = null;
        if ($vendorOwner !== null) {
            $answer = ProductAnswer::query()->firstOrCreate(
                [
                    'question_id' => $question->id,
                    'responder_id' => $vendorOwner->id,
                    'responder_type' => VendorAdmin::class,
                ],
                [
                    'answer' => 'Yes — every unit we ship comes with a 12-month vendor warranty covering manufacturing defects. Reach out to our support if you ever need a replacement.',
                    'is_official' => 1,
                    'helpful_count' => 3,
                ]
            );
        }

        $this->seedStatistics('ShowcaseReviewSeeder', [
            'Tenant' => $tenant->code,
            'Vendor' => $vendor->slug,
            'Review created' => $review->wasRecentlyCreated ? 'yes' : 'no (updated)',
            'Review response created' => $response?->wasRecentlyCreated ? 'yes' : ($response !== null ? 'no (updated)' : 'skipped (no vendor owner found)'),
            'Rating summary created' => $summary->wasRecentlyCreated ? 'yes' : 'no (updated)',
            'Product question created' => $question->wasRecentlyCreated ? 'yes' : 'no (existing)',
            'Product answer created' => $answer?->wasRecentlyCreated ? 'yes' : ($answer !== null ? 'no (existing)' : 'skipped (no vendor owner found)'),
        ]);
    }
}
