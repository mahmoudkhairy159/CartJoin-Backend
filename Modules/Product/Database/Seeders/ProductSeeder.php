<?php

declare(strict_types=1);

namespace Modules\Product\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Enums\WeightUnit;
use Modules\Product\App\Jobs\ImportSeedProductImage;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductImage;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;

/**
 * Seeds realistic consumer products for every demo tenant (EN + AR).
 *
 * Each product is modeled on a real-world item (iPhone 15 Pro, PlayStation 5,
 * Nike Air Force 1, IKEA MALM, Dyson V15, …), linked to the matching seeded
 * brand and one or two seeded categories, and given a real-world price on its
 * default variant so the catalog is storefront-visible (scopePublished
 * requires price > 0 — an admin-created product with price 0 is not).
 *
 * The SIMPLE-type observer auto-creates the default variant with price 0; this
 * seeder then sets a realistic price on it. Every definition carries an
 * `image` — a demo photo used on the cover and primary gallery image while the
 * maintenance queue imports its responsive renditions. Products sell
 * through the tenant's first APPROVED vendor (tenant_vendors), so orders
 * group per vendor like real checkouts. Slugs are kebab-case from the
 * English name; SKU is tenant-scoped "<BRAND>-<SLUG>". Idempotent by
 * (tenant_id, en.name). Requires TenantSeeder, BrandSeeder, CategorySeeder
 * and the tenant-vendor approvals.
 */
class ProductSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('ProductSeeder: no tenants found — run TenantSeeder first.');

            return;
        }

        $created = 0;
        $updated = 0;

        foreach ($tenants as $tenant) {
            // brand en-name => id and leaf-category en-slug => id for this tenant.
            $brandIds = Brand::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->with('translations')
                ->get(['id'])
                ->keyBy(fn (Brand $brand) => $this->brandKey($brand));
            $categoryIds = Category::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->with('translations')
                ->whereHas('translations', fn ($q) => $q->where('locale', 'en'))
                ->get(['id'])
                ->keyBy(fn (Category $category) => $this->categoryKey($category));

            // The demo catalog sells through the tenant's first approved
            // vendor — orders then group per vendor like real checkouts do
            // (products without a vendor produce vendor-less orders).
            $approvedVendorId = DB::table('tenant_vendors')
                ->where('tenant_id', $tenant->id)
                ->where('status', TenantVendorStatus::APPROVED->value)
                ->orderBy('id')
                ->value('vendor_id');

            foreach ($this->productDefinitions() as $definition) {
                $brandId = $brandIds->get($definition['brand'])?->id;
                if ($brandId === null) {
                    continue;
                }

                $product = Product::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->whereHas('translations', function ($query) use ($definition): void {
                        $query->where('locale', 'en')
                            ->where('name', $definition['name:en']);
                    })
                    ->first();

                $existed = $product !== null;

                if ($product === null) {
                    $product = new Product;
                    $product->tenant_id = $tenant->id;
                }

                $sku = strtoupper(substr($definition['brand'], 0, 3)).'-'.strtoupper(str_replace([' ', "'", '&'], ['-', '', ''], $definition['slug:en']));

                $product->brand_id = $brandId;
                $product->vendor_id = $approvedVendorId;
                $product->type = ProductType::from($definition['type']);
                $product->status = ProductStatus::from($definition['status']);
                $product->sku = $sku;
                $product->slug = $definition['slug:en'];
                $imageUrl = $definition['image'];
                if (! $product->exists || $product->image !== ImportSeedProductImage::destination($imageUrl, (int) $product->id)) {
                    $product->image = $imageUrl;
                }
                $product->is_featured = $definition['is_featured'];
                $product->weight = $definition['weight'];
                $product->weight_unit = WeightUnit::from($definition['weight_unit']);
                $product->published_at = $definition['status'] === ProductStatus::ACTIVE->value
                    ? Carbon::now()->subDays(rand(10, 240))
                    : null;

                $product->translateOrNew('en')->name = $definition['name:en'];
                $product->translateOrNew('en')->slug = $definition['slug:en'];
                $product->translateOrNew('en')->description = $definition['description:en'];
                $product->translateOrNew('ar')->name = $definition['name:ar'];
                $product->translateOrNew('ar')->slug = $definition['slug:en'].'-ar';
                $product->translateOrNew('ar')->description = $definition['description:ar'];
                $product->save();

                // Mirror the primary photo into the gallery so the detail page
                // has an image even before real media is uploaded.
                $primary = ProductImage::query()->firstOrNew(['product_id' => $product->id, 'sort_order' => 0]);
                if (! $primary->exists || $primary->path !== ImportSeedProductImage::destination($imageUrl, (int) $primary->id, gallery: true)) {
                    $primary->path = $imageUrl;
                }
                $primary->fill(['alt_text' => $definition['name:en'], 'is_primary' => true, 'variant_id' => null])->save();

                if (($product->image === $imageUrl || $primary->path === $imageUrl)
                    && $product->getConnection()->getDriverName() !== 'sqlite'
                    && config('queue.default') !== 'sync') {
                    ImportSeedProductImage::dispatch((int) $tenant->id, (int) $product->id, (int) $primary->id, $imageUrl)
                        ->onQueue('maintenance')->afterCommit();
                }

                // Attach 1–2 seeded categories when their slugs resolve.
                $categoryAttachments = collect($definition['categories'])
                    ->map(fn (string $slug) => $categoryIds->get($slug)?->id)
                    ->filter()
                    ->unique()
                    ->values();
                if ($categoryAttachments->isNotEmpty()) {
                    $product->categories()->sync($categoryAttachments->all());
                }

                // The observer created a price-0 default variant for SIMPLE
                // products; give it a realistic price so it is publishable.
                // VARIABLE seeds ship with no variants at all — create a priced
                // default for them too, otherwise scopePublished excludes them
                // and the storefront detail route 404s. A raw upsert sidesteps
                // the tenancy creating-event (seeding runs centrally).
                DB::table('product_variants')->updateOrInsert(
                    ['product_id' => $product->id, 'tenant_id' => $tenant->id],
                    [
                        'sku' => $sku.'-DEFAULT',
                        // Definitions retain source prices in piasters; the
                        // DECIMAL column stores whole EGP with two decimals.
                        'price' => bcdiv((string) $definition['price'], '100', 2),
                        'is_active' => 1,
                        'sort_order' => 0,
                        'updated_at' => Carbon::now(),
                        'created_at' => Carbon::now(),
                    ],
                );

                $existed ? $updated++ : $created++;
            }
        }

        $this->seedStatistics('ProductSeeder', [
            'Tenants seeded' => $tenants->count(),
            'Products created' => $created,
            'Products updated' => $updated,
            'Products in database' => Product::withoutGlobalScopes()->count(),
        ]);
    }

    /** Resolve a brand's en translation name as the definition key. */
    private function brandKey(Brand $brand): string
    {
        return (string) $brand->translate('en')?->name;
    }

    /** Stable demo photography CDN URL for a verified Unsplash photo id. */
    private function unsplash(string $photoId): string
    {
        return "https://images.unsplash.com/photo-{$photoId}?auto=format&fit=crop&w=1200&q=80";
    }

    /** Resolve a category's en translation slug as the definition key. */
    private function categoryKey(Category $category): string
    {
        return (string) $category->translate('en')?->slug;
    }

    /**
     * Real-world consumer products. `brand` matches BrandSeeder's en names;
     * `categories` match CategorySeeder's en slugs (unresolvable ones are
     * skipped). Source prices are illustrative EGP piasters, converted to
     * DECIMAL EGP amounts before storage. `image` is
     * a demo photo URL matching the product (absolute URLs are stored as-is).
     *
     * @return list<array{
     *     brand: string,
     *     categories: list<string>,
     *     type: int,
     *     status: int,
     *     is_featured: bool,
     *     weight: float,
     *     weight_unit: int,
     *     price: int,
     *     image: string,
     *     slug:en: string,
     *     name:en: string,
     *     description:en: string,
     *     name:ar: string,
     *     description:ar: string
     * }>
     */
    private function productDefinitions(): array
    {
        return [
            [
                'brand' => 'Beauty',
                'categories' => ['water-heaters'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => true,
                'weight' => 8.0,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 1399000,
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-01.webp',
                'slug:en' => 'beauty-digital-instant-water-heater-11kw-gray-p1011k',
                'name:en' => 'Beauty Digital Instant Water Heater 11kW Gray P1011K',
                'description:en' => '11kW digital instant water heater covering two showers or a jacuzzi, with one-click temperature control.',
                'name:ar' => 'سخان كهربائي فوري بيورتي ديجيتال 11 كيلو رصاصي موديل P1011K',
                'description:ar' => 'سخان فوري ديجيتال 11 كيلو يغطي شاورين في نفس الوقت مع ضبط حرارة بنقرة واحدة.',
            ],
            [
                'brand' => 'Luxsell',
                'categories' => ['space-heaters'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => true,
                'weight' => 6.5,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 191500,
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-02.jpg',
                'slug:en' => 'luxsell-quartz-heater-2200w-ks2760bl',
                'name:en' => 'Luxsell Square Quartz Heater 2200W KS-2760BL',
                'description:en' => 'Square electric heater with four quartz candles and instant high-heat output at 2200W.',
                'name:ar' => 'دفاية كهربائية مربعة 4 شمعة لوكسيل 2200 وات موديل KS-2760BL',
                'description:ar' => 'دفاية كهربائية مربعة بأربع شموع كوارتز مع تدفئة فورية بقدرة 2200 وات.',
            ],
            [
                'brand' => 'Fresh',
                'categories' => ['refrigerators-freezers'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => true,
                'weight' => 62.0,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 2454900,
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-03.jpg',
                'slug:en' => 'fresh-no-frost-fridge-426l-fnt-ms540liwg',
                'name:en' => 'Fresh No-Frost Digital Fridge 426L Gray FNT-MS540LIWG',
                'description:en' => '426L top-freezer fridge with inverter compressor, multi-flow cooling and a plasma ion filter — Egyptian made with a 10-year compressor warranty.',
                'name:ar' => 'ثلاجة فريش نوفروست ديجيتال رمادي FNT-MS540LIWG موديل 500023660',
                'description:ar' => 'ثلاجة 426 لتر بفريزر علوي وكمبروسر انفرتر وتبريد متعدد التدفق وفلتر بلازما أيوني — صناعة مصرية بضمان 10 سنوات.',
            ],
            [
                'brand' => 'Tawheed & Nour House',
                'categories' => ['tables-tv-units'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => true,
                'weight' => 48.0,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 1262700,
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-04.png',
                'slug:en' => 'tv-unit-coffee-table-set-white-beige',
                'name:en' => 'TV Unit + Coffee Table Set — European Wood & MDF, White/Beige',
                'description:en' => 'Matching TV unit and coffee table in European wood and MDF to organize the screen area.',
                'name:ar' => 'وحدة تلفزيون + ترابيزة قهوة خشب أوروبي + MDF أبيض وبيچ',
                'description:ar' => 'وحدة تلفزيون وترابيزة قهوة متناسقة من الخشب الأوروبي وMDF لتنظيم منطقة الشاشة.',
            ],
            [
                'brand' => 'Tawheed & Nour House',
                'categories' => ['bookcases'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 26.0,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 781900,
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-05.png',
                'slug:en' => 'grad-bookcase-white-100x140x30',
                'name:en' => 'Graduated White MDF Bookcase — 100×140×30 cm',
                'description:en' => 'Stepped white bookcase for books and décor with efficient vertical storage.',
                'name:ar' => 'مكتبة MDF أبيض متدرجة - 100×140×30 سم',
                'description:ar' => 'مكتبة بيضاء متدرجة لترتيب الكتب والديكور مع استغلال المساحة الرأسية.',
            ],
            [
                'brand' => 'Tawheed & Nour House',
                'categories' => ['shoe-cabinets'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 24.0,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 1043900,
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-06.png',
                'slug:en' => 'shoe-cabinet-mdf-4-shelves-white-beige-38x120x96',
                'name:en' => 'MDF Shoe Cabinet, 4 Shelves, White/Beige — 38×120×96 cm',
                'description:en' => 'Four-shelf shoe cabinet that keeps the entrance tidy.',
                'name:ar' => 'جزامة MDF 4 أرفف أبيض وبيچ - 38×120×96 سم',
                'description:ar' => 'جزامة بأربعة أرفف تنظّم الأحذية وتحافظ على ترتيب المدخل.',
            ],
            [
                'brand' => 'Tawheed & Nour House',
                'categories' => ['dressers-nightstands'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 32.0,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 1039500,
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-07.png',
                'slug:en' => '8-drawer-unit-white-80x90x45',
                'name:en' => 'White MDF 8-Drawer Unit — 80×90×45 cm',
                'description:en' => 'Eight-drawer storage unit for daily essentials.',
                'name:ar' => 'وحدة أدراج MDF 8 أدراج أبيض - 80×90×45 سم',
                'description:ar' => 'وحدة تخزين بثمانية أدراج للاحتياجات اليومية.',
            ],
            [
                'brand' => 'Tawheed & Nour House',
                'categories' => ['wardrobes'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => true,
                'weight' => 78.0,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 2134700,
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-08.png',
                'slug:en' => '3-door-wardrobe-white-brown-210x120x50',
                'name:en' => 'MDF 3-Door Wardrobe, White/Brown — 210×120×50 cm',
                'description:en' => 'Three-door wardrobe for clothes and belongings.',
                'name:ar' => 'دولاب MDF 3 ضلف أبيض وبني - 210×120×50 سم',
                'description:ar' => 'دولاب بثلاث ضلف لتنظيم الملابس والمقتنيات.',
            ],
            [
                'brand' => 'Tawheed & Nour House',
                'categories' => ['beds'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 41.0,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 723100,
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-09.png',
                'slug:en' => 'upholstered-bed-gray-200x100',
                'name:en' => 'Upholstered Bed, Gray — 200×100 cm with 120 cm Headboard',
                'description:en' => 'Upholstered bedroom bed with a 120 cm headboard.',
                'name:ar' => 'سرير منجد رمادي - 200×100 سم برأس 120 سم',
                'description:ar' => 'سرير منجد لغرفة النوم برأس سرير 120 سم.',
            ],
            [
                'brand' => 'Tawheed & Nour House',
                'categories' => ['coffee-corners'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 18.0,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 478900,
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-10.png',
                'slug:en' => 'coffee-corner-off-white-bottle-rack-80x80x30',
                'name:en' => 'Off-White MDF Coffee Corner with Bottle Rack — 80×80×30 cm',
                'description:en' => 'Compact coffee corner with an integrated bottle rack.',
                'name:ar' => 'ركن قهوة MDF أوف وايت بحامل زجاجات - 80×80×30 سم',
                'description:ar' => 'ركن قهوة مدمج بحامل زجاجات مدمج.',
            ],
            [
                'brand' => 'Tawheed & Nour House',
                'categories' => ['display-niches'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 20.0,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 523600,
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-11.png',
                'slug:en' => 'display-niche-white-5-shelves-30x141x30',
                'name:en' => 'White MDF Display Niche with 5 Shelves — 30×141×30 cm',
                'description:en' => 'Five-shelf display niche for home décor pieces.',
                'name:ar' => 'نيش عرض MDF أبيض بخمسة أرفف - 30×141×30 سم',
                'description:ar' => 'نيش عرض بخمسة أرفف للقطع المنزلية والديكور.',
            ],
            [
                'brand' => 'Omr Cotton',
                'categories' => ['innerwear'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 0.3,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 27000,
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-12.jpg',
                'slug:en' => 'winter-womens-inner-trousers-omr-cotton',
                'name:en' => 'Women\'s Winter Inner Trousers — Omr Cotton',
                'description:en' => 'High-quality cotton winter base layer trousers, warm and breathable.',
                'name:ar' => 'بنطلون حريمي داخلي شتوي - اقطان عمر',
                'description:ar' => 'بنطلون داخلي شتوي من قطن عالي الجودة دافئ ومريح.',
            ],
            [
                'brand' => 'Comfort Originals',
                'categories' => ['slippers'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 0.4,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 37000,
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-13.jpg',
                'slug:en' => 'womens-eva-medical-slippers-comfort-originals',
                'name:en' => 'Women\'s EVA Medical Slippers — Comfort Originals',
                'description:en' => 'Lightweight EVA-sole medical slippers for comfortable daily use.',
                'name:ar' => 'شبشب حريمي طبي نعل ايفا COMFORT ORIGINALS',
                'description:ar' => 'شبشب طبي بنعل ايفا خفيف ومرن للاستخدام اليومي.',
            ],
        ];
    }
}
