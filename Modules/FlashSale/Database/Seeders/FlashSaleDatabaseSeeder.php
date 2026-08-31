<?php

namespace Modules\FlashSale\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\FlashSale\App\Enums\FlashSaleStatus;

class FlashSaleDatabaseSeeder extends Seeder
{
    /**
     * Realistic flash-sale calendar based on common online retail events:
     * electronics deal days, beauty edits, home refreshes, sports drops.
     */
    public function run(): void
    {
        $tenantIds = DB::table('tenants')->where('is_active', 1)->orderBy('id')->limit(5)->pluck('id');
        if ($tenantIds->isEmpty()) {
            return;
        }

        $now = now()->utc();
        $existingSeederSaleIds = DB::table('flash_sales')
            ->where('created_by_type', 'seeder')
            ->pluck('id');

        if ($existingSeederSaleIds->isNotEmpty()) {
            DB::table('flash_sale_products')->whereIn('flash_sale_id', $existingSeederSaleIds)->delete();
            DB::table('flash_sale_translations')->whereIn('flash_sale_id', $existingSeederSaleIds)->delete();
            DB::table('flash_sales')->whereIn('id', $existingSeederSaleIds)->delete();
        }

        $campaigns = [
            ['name' => '48-Hour Electronics Rush', 'ar' => 'اندفاع الإلكترونيات خلال 48 ساعة', 'status' => FlashSaleStatus::ACTIVE, 'start' => -1, 'end' => 2],
            ['name' => 'Weekend Beauty Flash', 'ar' => 'عرض الجمال الخاطف لنهاية الأسبوع', 'status' => FlashSaleStatus::DRAFT, 'start' => 3, 'end' => 6],
            ['name' => 'Home Refresh Deals', 'ar' => 'عروض تجديد المنزل', 'status' => FlashSaleStatus::ACTIVE, 'start' => -2, 'end' => 5],
            ['name' => 'Sneaker Drop Savings', 'ar' => 'تخفيضات إطلاق الأحذية الرياضية', 'status' => FlashSaleStatus::DRAFT, 'start' => 7, 'end' => 10],
            ['name' => 'Grocery Stock-Up Hour', 'ar' => 'ساعة تخزين البقالة', 'status' => FlashSaleStatus::ENDED, 'start' => -10, 'end' => -8],
        ];

        foreach ($tenantIds as $index => $tenantId) {
            $campaign = $campaigns[$index % count($campaigns)];
            $saleId = DB::table('flash_sales')->insertGetId([
                'tenant_id' => $tenantId,
                'status' => $campaign['status']->value,
                'starts_at' => $now->copy()->addDays($campaign['start']),
                'ends_at' => $now->copy()->addDays($campaign['end']),
                'image' => null,
                'created_by_type' => 'seeder',
                'created_by_id' => null,
                'updated_by_type' => 'seeder',
                'updated_by_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->translation($saleId, 'en', $campaign['name']);
            $this->translation($saleId, 'ar', $campaign['ar']);
            $this->attachProducts($saleId, (int) $tenantId, $index);
        }
    }

    private function translation(int $saleId, string $locale, string $name): void
    {
        DB::table('flash_sale_translations')->insert([
            'flash_sale_id' => $saleId,
            'locale' => $locale,
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => $locale === 'en'
                ? 'Limited-time marketplace discounts inspired by live retail deal calendars.'
                : 'خصومات سوق محدودة الوقت مستوحاة من حملات المتاجر الإلكترونية الفعلية.',
        ]);
    }

    private function attachProducts(int $saleId, int $tenantId, int $offset): void
    {
        $variants = DB::table('product_variants')
            ->where('tenant_id', $tenantId)
            ->where('is_active', 1)
            ->orderBy('id')
            ->skip($offset * 2)
            ->limit(4)
            ->get(['id', 'price']);

        foreach ($variants as $position => $variant) {
            $price = (float) $variant->price;
            $discount = [0.82, 0.76, 0.68, 0.55][$position % 4];
            DB::table('flash_sale_products')->insert([
                'flash_sale_id' => $saleId,
                'tenant_id' => $tenantId,
                'variant_id' => $variant->id,
                'sale_price' => max(1, round($price * $discount, 2)),
                'stock_limit' => [25, 40, 60, 100][$position % 4],
                'sold_count' => [3, 8, 13, 21][$position % 4],
                'is_active' => 1,
            ]);
        }
    }
}
