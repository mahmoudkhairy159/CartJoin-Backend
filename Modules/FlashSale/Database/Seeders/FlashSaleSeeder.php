<?php

declare(strict_types=1);

namespace Modules\FlashSale\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;

/**
 * Seeds a realistic bilingual flash-sale calendar and discounted products.
 *
 * Idempotent by (tenant_id, English slug). Requires TenantSeeder and
 * ProductSeeder so each campaign can attach tenant-owned product variants.
 */
class FlashSaleSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('FlashSaleSeeder: no tenants found — run TenantSeeder first.');

            return;
        }

        $created = 0;
        $updated = 0;
        $attachedProducts = 0;
        $now = Carbon::now('UTC');

        foreach ($tenants as $tenant) {
            $variants = ProductVariant::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('is_active', 1)
                ->where('price', '>', 0)
                ->orderBy('id')
                ->get(['id', 'price']);

            foreach ($this->flashSaleDefinitions() as $saleIndex => $definition) {
                $flashSale = FlashSale::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->whereHas('translations', function ($query) use ($definition): void {
                        $query->where('locale', 'en')
                            ->where('slug', $definition['slug']);
                    })
                    ->first();

                $existed = $flashSale !== null;

                if ($flashSale === null) {
                    $flashSale = new FlashSale;
                    $flashSale->tenant_id = $tenant->id;
                }

                $flashSale->status = $definition['status'];
                // Keep the seeded active and upcoming storefront examples available.
                if ($definition['status'] === FlashSaleStatus::ACTIVE) {
                    $flashSale->starts_at = $now->copy()->subHours(2);
                    $flashSale->ends_at = $now->copy()->addDays(30);
                } else {
                    $flashSale->starts_at = $now->copy()->addDays($definition['starts_offset_days']);
                    $flashSale->ends_at = $now->copy()->addDays($definition['ends_offset_days']);
                }
                if (in_array($definition['status'], [FlashSaleStatus::DRAFT, FlashSaleStatus::ACTIVE], true)) {
                    $flashSale->published_at ??= $now->copy()->subDay();
                }
                $flashSale->translateOrNew('en')->name = $definition['name:en'];
                $flashSale->translateOrNew('en')->slug = $definition['slug'];
                $flashSale->translateOrNew('en')->description = $definition['description:en'];
                $flashSale->translateOrNew('ar')->name = $definition['name:ar'];
                $flashSale->translateOrNew('ar')->slug = $definition['slug'].'-ar';
                $flashSale->translateOrNew('ar')->description = $definition['description:ar'];
                $flashSale->save();

                $attachedProducts += $this->syncProducts(
                    $flashSale,
                    $variants->slice($saleIndex * 3)->take(4)->values()->all(),
                    $definition['discount_percent'],
                );

                $existed ? $updated++ : $created++;
            }
        }

        $this->seedStatistics('FlashSaleSeeder', [
            'Tenants seeded' => $tenants->count(),
            'Flash sales created' => $created,
            'Flash sales updated' => $updated,
            'Products attached' => $attachedProducts,
            'Flash sales in database' => FlashSale::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @param  list<ProductVariant>  $variants
     */
    private function syncProducts(FlashSale $flashSale, array $variants, int $discountPercent): int
    {
        $variantIds = [];

        foreach ($variants as $position => $variant) {
            $variantIds[] = $variant->id;
            $discounted = bcdiv(
                bcmul((string) $variant->price, (string) (100 - $discountPercent), 4),
                '100',
                2,
            );
            $salePrice = bccomp($discounted, '0.01', 2) < 0 ? '0.01' : $discounted;

            FlashSaleProduct::withoutGlobalScopes()->updateOrCreate(
                [
                    'flash_sale_id' => $flashSale->id,
                    'variant_id' => $variant->id,
                ],
                [
                    'tenant_id' => $flashSale->tenant_id,
                    'sale_price' => $salePrice,
                    'stock_limit' => [25, 40, 60, 100][$position % 4],
                    'sold_count' => [3, 8, 13, 21][$position % 4],
                    'is_active' => true,
                ],
            );
        }

        $staleProducts = FlashSaleProduct::withoutGlobalScopes()
            ->where('flash_sale_id', $flashSale->id);

        if ($variantIds === []) {
            $staleProducts->delete();
        } else {
            $staleProducts->whereNotIn('variant_id', $variantIds)->delete();
        }

        return count($variantIds);
    }

    /**
     * @return list<array{
     *     slug: string,
     *     name:en: string,
     *     description:en: string,
     *     name:ar: string,
     *     description:ar: string,
     *     status: FlashSaleStatus,
     *     starts_offset_days: int,
     *     ends_offset_days: int,
     *     discount_percent: int
     * }>
     */
    private function flashSaleDefinitions(): array
    {
        return [
            [
                'slug' => '48-hour-electronics-rush',
                'name:en' => '48-Hour Appliances Rush',
                'description:en' => 'Two days of limited-stock savings on water heaters, room heaters and refrigerators.',
                'name:ar' => 'عرض الأجهزة خلال 48 ساعة',
                'description:ar' => 'يومان من التخفيضات محدودة الكمية على السخانات والدفايات والثلاجات.',
                'status' => FlashSaleStatus::ACTIVE,
                'starts_offset_days' => -1,
                'ends_offset_days' => 1,
                'discount_percent' => 18,
            ],
            [
                'slug' => 'weekend-beauty-flash',
                'name:en' => 'Weekend Innerwear Flash',
                'description:en' => 'A weekend edit of cotton base layers and winter innerwear.',
                'name:ar' => 'عرض الملابس الداخلية لنهاية الأسبوع',
                'description:ar' => 'تشكيلة لنهاية الأسبوع من الطبقات القطنية والملابس الداخلية الشتوية.',
                'status' => FlashSaleStatus::DRAFT,
                'starts_offset_days' => 3,
                'ends_offset_days' => 6,
                'discount_percent' => 24,
            ],
            [
                'slug' => 'home-refresh-deals',
                'name:en' => 'Home Refresh Deals',
                'description:en' => 'Limited-time prices on our own MDF line — bedrooms, wardrobes and living pieces.',
                'name:ar' => 'عروض تجديد المنزل',
                'description:ar' => 'أسعار محدودة الوقت على خط الـ MDF الخاص بنا — غرف نوم ودواليب وقطع معيشة.',
                'status' => FlashSaleStatus::ACTIVE,
                'starts_offset_days' => -2,
                'ends_offset_days' => 5,
                'discount_percent' => 15,
            ],
            [
                'slug' => 'sneaker-drop-savings',
                'name:en' => 'Slippers Drop Savings',
                'description:en' => 'Early savings on fresh medical and everyday slippers.',
                'name:ar' => 'تخفيضات الشباشب الجديدة',
                'description:ar' => 'تخفيضات مبكرة على الشباشب الطبية واليومية الجديدة.',
                'status' => FlashSaleStatus::DRAFT,
                'starts_offset_days' => 7,
                'ends_offset_days' => 10,
                'discount_percent' => 20,
            ],
            [
                'slug' => 'grocery-stock-up-hour',
                'name:en' => 'Furniture Clearance Hour',
                'description:en' => 'A completed one-hour clearance for display niches and coffee corners.',
                'name:ar' => 'ساعة تصفية الأثاث',
                'description:ar' => 'حملة مكتملة لمدة ساعة على أنيش العرض وأركان القهوة.',
                'status' => FlashSaleStatus::ENDED,
                'starts_offset_days' => -10,
                'ends_offset_days' => -9,
                'discount_percent' => 12,
            ],
        ];
    }
}
