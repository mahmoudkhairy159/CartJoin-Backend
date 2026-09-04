<?php

declare(strict_types=1);

namespace Modules\Review\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Product\App\Models\Product;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Models\Review;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

/**
 * Approved product reviews with bilingual-friendly Egyptian shopper voice.
 */
class ReviewSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->limit(5)->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('ReviewSeeder: no tenants.');

            return;
        }

        $created = 0;
        $samples = $this->samples();

        foreach ($tenants as $tenant) {
            $users = User::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->orderBy('id')
                ->limit(5)
                ->get(['id']);

            $products = Product::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->orderBy('id')
                ->limit(8)
                ->get(['id']);

            if ($users->isEmpty() || $products->isEmpty()) {
                continue;
            }

            foreach ($products as $pIndex => $product) {
                $sample = $samples[$pIndex % count($samples)];
                $user = $users[$pIndex % $users->count()];

                $review = Review::withoutGlobalScopes()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'product_id' => $product->id,
                        'user_id' => $user->id,
                    ],
                    [
                        'order_item_id' => null,
                        'rating' => $sample['rating'],
                        'title' => $sample['title'],
                        'body' => $sample['body'],
                        'status' => ReviewStatus::APPROVED->value,
                        'is_verified_purchase' => 0,
                        'helpful_count' => $sample['helpful'],
                    ]
                );

                if ($review->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        $this->seedStatistics('ReviewSeeder', [
            'Reviews created' => $created,
            'Reviews in DB' => Review::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @return list<array{rating: int, title: string, body: string, helpful: int}>
     */
    private function samples(): array
    {
        return [
            [
                'rating' => 5,
                'title' => 'ممتاز والتوصيل سريع داخل القاهرة',
                'body' => 'Excellent quality and arrived next day to Nasr City. Packaging was solid.',
                'helpful' => 4,
            ],
            [
                'rating' => 4,
                'title' => 'قيمة ممتازة مقابل السعر',
                'body' => 'Good value in EGP. Would buy again from this seller in Alexandria.',
                'helpful' => 2,
            ],
            [
                'rating' => 5,
                'title' => 'As advertised — يعمل كما هو موضح',
                'body' => 'Setup was easy. Customer support replied on WhatsApp within an hour.',
                'helpful' => 7,
            ],
            [
                'rating' => 3,
                'title' => 'مقبول مع تأخير بسيط في الشحن',
                'body' => 'Product is fine; delivery to Giza took 5 days instead of 3.',
                'helpful' => 1,
            ],
        ];
    }
}
