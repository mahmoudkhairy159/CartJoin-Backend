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
                        'price' => $definition['price'],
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
     * skipped). Prices are realistic USD MSRPs in cents-integers. `image` is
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
            // --- Apple ---
            [
                'brand' => 'Apple',
                'categories' => ['smartphones'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => true,
                'weight' => 0.187,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 99900,
                'image' => $this->unsplash('1592750475338-74b7b21085ab'),
                'slug:en' => 'iphone-15-pro-256gb',
                'name:en' => 'iPhone 15 Pro 256GB',
                'description:en' => 'Titanium flagship smartphone with the A17 Pro chip, 48MP main camera and USB-C.',
                'name:ar' => 'آيفون 15 برو 256 جيجابايت',
                'description:ar' => 'هاتف رائد بهيكل التيتانيوم ومعالج A17 Pro وكاميرا رئيسية 48 ميجابكسل ومنفذ USB-C.',
            ],
            [
                'brand' => 'Apple',
                'categories' => ['laptops-computers'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => true,
                'weight' => 1.55,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 129900,
                'image' => $this->unsplash('1517336714731-489689fd1ca8'),
                'slug:en' => 'macbook-air-13-m3',
                'name:en' => 'MacBook Air 13" M3',
                'description:en' => 'Ultralight laptop with the M3 chip, 13-inch Liquid Retina display and 18-hour battery.',
                'name:ar' => 'ماك بوك اير 13 بوصة M3',
                'description:ar' => 'لابتوب فائق الخفة بمعالج M3 وشاشة Liquid Retina مقاس 13 بوصة وبطارية تدوم 18 ساعة.',
            ],
            [
                'brand' => 'Apple',
                'categories' => ['audio-devices'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 0.053,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 24900,
                'image' => $this->unsplash('1572569511254-d8f925fe2cbb'),
                'slug:en' => 'airpods-pro-2-usb-c',
                'name:en' => 'AirPods Pro (2nd gen, USB-C)',
                'description:en' => 'Active-noise-cancelling earbuds with adaptive transparency and MagSafe charging case.',
                'name:ar' => 'إيربودز برو الجيل الثاني USB-C',
                'description:ar' => 'سماعات لاسلكية بعزل الضوضاء النشط ووضع الشفافية التكيفي وعلبة شحن MagSafe.',
            ],

            // --- Samsung ---
            [
                'brand' => 'Samsung',
                'categories' => ['smartphones'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => true,
                'weight' => 0.233,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 119900,
                'image' => $this->unsplash('1610945265064-0e34e5519bbf'),
                'slug:en' => 'galaxy-s24-ultra-512gb',
                'name:en' => 'Galaxy S24 Ultra 512GB',
                'description:en' => 'Flagship with a 6.8" QHD+ display, 200MP camera and built-in S Pen.',
                'name:ar' => 'جالكسي S24 ألترا 512 جيجابايت',
                'description:ar' => 'هاتف رائد بشاشة 6.8 بوصة QHD+ وكاميرا 200 ميجابكسل وقلم S Pen مدمج.',
            ],
            [
                'brand' => 'Samsung',
                'categories' => ['tv-home-entertainment'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 16.7,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 127900,
                'image' => $this->unsplash('1593359677879-a4bb92f829d1'),
                'slug:en' => 'samsung-qled-4k-55',
                'name:en' => 'Samsung 55" QLED 4K Smart TV',
                'description:en' => 'Quantum Dot 4K smart TV with Tizen OS and Object Tracking Sound.',
                'name:ar' => 'تلفزيون سامسونج كيو إل إي دي 55 بوصة 4K',
                'description:ar' => 'تلفزيون ذكي 4K بتقنية Quantum Dot ونظام Tizen وصوت Object Tracking.',
            ],

            // --- Sony / PlayStation ---
            [
                'brand' => 'Sony',
                'categories' => ['video-games'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => true,
                'weight' => 4.5,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 49900,
                'image' => $this->unsplash('1606144042614-b2417e99c4e3'),
                'slug:en' => 'playstation-5-slim-disc',
                'name:en' => 'PlayStation 5 Slim (Disc Edition)',
                'description:en' => 'Next-gen console with an ultra-fast SSD, 4K gaming and a 4K Blu-ray drive.',
                'name:ar' => 'بلايستيشن 5 سليم (نسخة الديسك)',
                'description:ar' => 'جهاز ألعاب من الجيل الجديد بسرعة SSD فائقة وألعاب بدقة 4K ومحرك أقراص بلو راي.',
            ],
            [
                'brand' => 'Sony',
                'categories' => ['audio-devices'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 0.25,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 37900,
                'image' => $this->unsplash('1505740420928-5e560c06d30e'),
                'slug:en' => 'sony-wh-1000xm5',
                'name:en' => 'Sony WH-1000XM5 Wireless Headphones',
                'description:en' => 'Industry-leading noise cancelling over-ear headphones with 30-hour battery.',
                'name:ar' => 'سماعات سوني WH-1000XM5 اللاسلكية',
                'description:ar' => 'سماعات رأس لاسلكية بأفضل عزل ضوضاء وبطارية تدوم 30 ساعة.',
            ],

            // --- Nike / sportswear ---
            [
                'brand' => 'Nike',
                'categories' => ['sneakers'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => true,
                'weight' => 0.4,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 11500,
                'image' => $this->unsplash('1542291026-7eec264c27ff'),
                'slug:en' => 'nike-air-force-1-07',
                'name:en' => 'Nike Air Force 1 \'07',
                'description:en' => 'The classic low-top silhouette in crisp leather with Air cushioning.',
                'name:ar' => 'نايكي إير فورس 1 \'07',
                'description:ar' => 'التصميم الكلاسيكي المنخفض بجلد فاخر ووسادة هوائية مريحة.',
            ],
            [
                'brand' => 'Nike',
                'categories' => ['exercise-fitness', 'mens-clothing'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 0.3,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 7500,
                'image' => $this->unsplash('1521572163474-6864f9cf17ab'),
                'slug:en' => 'nike-dri-fit-training-t-shirt',
                'name:en' => 'Nike Dri-FIT Training T-Shirt',
                'description:en' => 'Moisture-wicking polyester tee built for training sessions.',
                'name:ar' => 'تيشيرت تدريب نايكي دراي-فيت',
                'description:ar' => 'تيشيرت بوليستر سريع الامتصاص مصمم لجلسات التدريب.',
            ],
            [
                'brand' => 'Adidas',
                'categories' => ['sneakers'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 0.36,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 14000,
                'image' => $this->unsplash('1595950653106-6c9ebd614d3a'),
                'slug:en' => 'adidas-ultraboost-light',
                'name:en' => 'adidas Ultraboost Light',
                'description:en' => 'Light BOOST-cushioned running shoe with a Primeknit upper.',
                'name:ar' => 'أديداس ألترابوست لايت',
                'description:ar' => 'حذاء جري خفيف بوسادة BOOST وجزء علوي منسوج Primeknit.',
            ],

            // --- Home & appliances ---
            [
                'brand' => 'Dyson',
                'categories' => ['home-appliances'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => true,
                'weight' => 3.1,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 74900,
                'image' => $this->unsplash('1558317374-067fb5f30001'),
                'slug:en' => 'dyson-v15-detect-absolute',
                'name:en' => 'Dyson V15 Detect Absolute',
                'description:en' => 'Cordless vacuum with laser dust detection and a piezo particle sensor.',
                'name:ar' => 'دايسون V15 ديتيكت أبسولوت',
                'description:ar' => 'مكنسة لاسلكية بكشف الغبار بالليزر ومستشعر جزيئات بييزو.',
            ],
            [
                'brand' => 'IKEA',
                'categories' => ['furniture'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 38.0,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 19900,
                'image' => $this->unsplash('1524758631624-e2822e304c36'),
                'slug:en' => 'ikea-malm-desk-105x58',
                'name:en' => 'IKEA MALM Desk 105x58 cm',
                'description:en' => 'Brushed-veneer writing desk with a pull-out back panel and drawer.',
                'name:ar' => 'مكتب ايكيا مالم 105×58 سم',
                'description:ar' => 'مكتب طباعة بتشطيب مصقول مع لوح خلفي قابل للسحب ودرج.',
            ],
            [
                'brand' => 'LG',
                'categories' => ['home-appliances'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 72.0,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 89900,
                'image' => $this->unsplash('1626806787461-102c1bfaaea1'),
                'slug:en' => 'lg-washer-9kg-ai-dd',
                'name:en' => 'LG 9kg AI DD Front-Load Washer',
                'description:en' => 'Smart front-load washer with AI Direct Drive and steam hygiene cycle.',
                'name:ar' => 'غسالة LG 9 كجم بمحرك AI DD',
                'description:ar' => 'غسالة أمامية ذكية بمحرك AI Direct Drive وبرنامج بخار للتعقيم.',
            ],

            // --- Beauty ---
            [
                'brand' => 'L\'Oréal',
                'categories' => ['skincare'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 0.05,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 2900,
                'image' => $this->unsplash('1556228720-195a672e8a03'),
                'slug:en' => 'loreal-revitalift-hyaluronic-serum',
                'name:en' => "L'Oréal Revitalift Hyaluronic Acid Serum",
                'description:en' => 'Concentrated 1.5% hyaluronic acid serum for plumped, hydrated skin.',
                'name:ar' => 'سيروم لوريال ريفيتاليفيت بحمض الهيالورونيك',
                'description:ar' => 'سيروم مركز بحمض الهيالورونيك 1.5% لبشرة ممتلئة ورطبة.',
            ],

            // --- Grocery ---
            [
                'brand' => 'Philips',
                'categories' => ['coffee-tea'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 3.2,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 8900,
                'image' => $this->unsplash('1517668808822-9ebb02f2a0e6'),
                'slug:en' => 'philips-ep2231-espresso-machine',
                'name:en' => 'Philips EP2231 Espresso Machine',
                'description:en' => 'Compact bean-to-cup espresso machine with LatteGo milk system.',
                'name:ar' => 'مكينة قهوة فيليبس EP2231',
                'description:ar' => 'مكينة إسبريسو مدمجة من الحبوب إلى الكوب بنظام حليب LatteGo.',
            ],

            // --- Variable type + non-active statuses for moderation realism ---
            [
                'brand' => 'Xiaomi',
                'categories' => ['smartphones'],
                'type' => ProductType::VARIABLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 0.204,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 39900,
                'image' => $this->unsplash('1511707171634-5f897ff02aa9'),
                'slug:en' => 'xiaomi-redmi-note-13-pro',
                'name:en' => 'Xiaomi Redmi Note 13 Pro',
                'description:en' => 'Mid-range phone with a 200MP camera and 120Hz AMOLED display.',
                'name:ar' => 'شاومي ريدمي نوت 13 برو',
                'description:ar' => 'هاتف متوسط بكاميرا 200 ميجابكسل وشاشة AMOLED بمعدل 120 هرتز.',
            ],
            [
                'brand' => 'Zara',
                'categories' => ['womens-clothing'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::UNDER_REVIEW->value,
                'is_featured' => false,
                'weight' => 0.25,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 5900,
                'image' => $this->unsplash('1539533018447-63fcce2678e3'),
                'slug:en' => 'zara-oversized-wool-blend-coat',
                'name:en' => 'Zara Oversized Wool-Blend Coat',
                'description:en' => 'Oversized double-breasted coat in a warm wool blend.',
                'name:ar' => 'معطف زارا أوفرسايز بمزيج الصوف',
                'description:ar' => 'معطف واسع بطبقتين من مزيج صوف دافئ.',
            ],
            [
                'brand' => 'H&M',
                'categories' => ['mens-clothing'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::DRAFT->value,
                'is_featured' => false,
                'weight' => 0.2,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 1990,
                'image' => $this->unsplash('1620799140408-edc6dcb6d633'),
                'slug:en' => 'hm-regular-fit-oxford-shirt',
                'name:en' => 'H&M Regular Fit Oxford Shirt',
                'description:en' => 'Classic oxford-cotton shirt with a button-down collar.',
                'name:ar' => 'قميص إتش آند إم أوكسفورد بقصة عادية',
                'description:ar' => 'قميص أوكسفورد كلاسيكي بقطن وياقة بأزرار.',
            ],
            [
                'brand' => 'Puma',
                'categories' => ['sneakers'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::INACTIVE->value,
                'is_featured' => false,
                'weight' => 0.34,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 8500,
                'image' => $this->unsplash('1608231387042-66d1773070a5'),
                'slug:en' => 'puma-suede-classic-xxi',
                'name:en' => 'Puma Suede Classic XXI',
                'description:en' => 'Iconic suede sneaker with a soft foam sockliner.',
                'name:ar' => 'بوما سويد كلاسيك XXI',
                'description:ar' => 'حذاء سويد أيقوني بطبقة داخلية إسفنجية مريحة.',
            ],
            [
                'brand' => 'New Balance',
                'categories' => ['sneakers'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ARCHIVED->value,
                'is_featured' => false,
                'weight' => 0.35,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 13000,
                'image' => $this->unsplash('1560769629-975ec94e6a86'),
                'slug:en' => 'new-balance-990v6',
                'name:en' => 'New Balance 990v6',
                'description:en' => 'Made-in-USA running icon with FuelCell cushioning and pigskin suede.',
                'name:ar' => 'نيو بالانس 990v6',
                'description:ar' => 'أيقونة الجري الأمريكية بوسادة FuelCell وجلد سويد.',
            ],
            [
                'brand' => 'Sony',
                'categories' => ['video-games'],
                'type' => ProductType::SIMPLE->value,
                'status' => ProductStatus::ACTIVE->value,
                'is_featured' => false,
                'weight' => 0.11,
                'weight_unit' => WeightUnit::KG->value,
                'price' => 6900,
                'image' => $this->unsplash('1592840496694-26d035b52b48'),
                'slug:en' => 'dualsense-wireless-controller',
                'name:en' => 'DualSense Wireless Controller',
                'description:en' => 'PS5 controller with haptic feedback and adaptive triggers.',
                'name:ar' => 'يد تحكم DualSense اللاسلكية',
                'description:ar' => 'يد تحكم بلايستيشن 5 بردود فعل لمسية وأزرار تكيفية.',
            ],
        ];
    }
}
