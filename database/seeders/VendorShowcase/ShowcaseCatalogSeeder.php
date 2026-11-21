<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Pricing\App\Enums\ProductPriceType;
use Modules\Pricing\App\Models\ProductPrice;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Enums\WeightUnit;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductImage;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorActorType;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\TenantVendorTransition;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\Database\Seeders\VendorSeeder;

/**
 * Foundation layer of the "vendor showcase" scenario (see
 * `VendorShowcaseSeeder`): a fully-owned, fully-linked catalog for the
 * showcase vendor on the showcase tenant, so every downstream layer
 * (orders, commission, settlement, shipping, reviews, ...) has a real
 * vendor-owned product/variant to hang off of.
 *
 * Deliberately additive: this never touches `ProductSeeder`'s tenant-wide
 * catalog (every row it creates has a `showcase-` SKU prefix and its own
 * distinct product names), so it cannot regress the other 52 demo tenants.
 *
 * Anchors (resolved by natural key, never a hard-coded id, since ids shift
 * if the seed order or definitions upstream ever change):
 * - Tenant: `TEN001`, the Tawheed & Nour demo marketplace.
 * - Vendor: the same demo vendor used by the seeded dashboard account.
 */
class ShowcaseCatalogSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public const TENANT_CODE = 'TEN001';

    public const VENDOR_SLUG = VendorSeeder::DEMO_SLUG;

    /** Every showcase product/variant SKU starts with this so downstream seeders can find them without hard-coded ids. */
    public const SKU_PREFIX = 'SHOWCASE-';

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', self::TENANT_CODE)->first();
        $vendor = Vendor::withoutGlobalScopes()->where('slug', self::VENDOR_SLUG)->first();

        if (! $tenant || ! $vendor) {
            $this->command?->warn('ShowcaseCatalogSeeder: anchor tenant/vendor not found — run TenantSeeder/VendorSeeder first.');

            return;
        }

        $link = $this->ensureApprovedLink($tenant, $vendor);

        $brandIds = Brand::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->with('translations')
            ->get(['id'])
            ->keyBy(fn (Brand $brand) => (string) $brand->translate('en')?->name);
        $categoryIds = Category::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->with('translations')
            ->whereHas('translations', fn ($q) => $q->where('locale', 'en'))
            ->get(['id'])
            ->keyBy(fn (Category $category) => (string) $category->translate('en')?->slug);

        $locations = InventoryLocation::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->get(['id', 'code'])
            ->keyBy('code');

        $productsCreated = 0;
        $pricesCreated = 0;
        $balancesCreated = 0;

        foreach ($this->productDefinitions() as $definition) {
            $brandId = $brandIds->get($definition['brand'])?->id;

            $product = Product::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('sku', $definition['sku'])
                ->first();
            $existed = $product !== null;

            if ($product === null) {
                $product = new Product;
                $product->tenant_id = $tenant->id;
            }

            $product->vendor_id = $vendor->id;
            $product->brand_id = $brandId;
            $product->type = ProductType::SIMPLE;
            $product->status = ProductStatus::ACTIVE;
            $product->sku = $definition['sku'];
            $product->slug = $definition['slug'];
            $product->is_featured = $definition['is_featured'];
            $product->weight = $definition['weight'];
            $product->weight_unit = WeightUnit::KG;
            $product->published_at = $product->published_at ?? Carbon::now()->subDays(45);
            $product->translateOrNew('en')->name = $definition['name:en'];
            $product->translateOrNew('en')->slug = $definition['slug'];
            $product->translateOrNew('en')->description = $definition['description:en'];
            $product->translateOrNew('ar')->name = $definition['name:ar'];
            $product->translateOrNew('ar')->slug = $definition['slug'].'-ar';
            $product->translateOrNew('ar')->description = $definition['description:ar'];
            $product->save();

            // Mirror the primary photo into the gallery (same import
            // pipeline ProductSeeder uses) so the storefront never shows a
            // placeholder for showcase products.
            $imageUrl = $definition['image'] ?? null;
            if ($imageUrl !== null) {
                if ($product->image !== $imageUrl) {
                    $product->image = $imageUrl;
                    $product->save();
                }
                $primary = ProductImage::query()->firstOrNew(['product_id' => $product->id, 'sort_order' => 0]);
                if (! $primary->exists || $primary->path !== $imageUrl) {
                    $primary->path = $imageUrl;
                }
                $primary->fill(['alt_text' => $definition['name:en'], 'is_primary' => true, 'variant_id' => null])->save();
            }

            $categoryAttachments = collect($definition['categories'])
                ->map(fn (string $slug) => $categoryIds->get($slug)?->id)
                ->filter()
                ->values();
            if ($categoryAttachments->isNotEmpty()) {
                $product->categories()->sync($categoryAttachments->all());
            }

            $variant = ProductVariant::withoutGlobalScopes()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'sku' => $definition['sku'].'-DEFAULT'],
                [
                    'product_id' => $product->id,
                    'price' => $definition['price'],
                    'compare_at_price' => bcadd((string) $definition['price'], '20.00', 2),
                    'cost_price' => bcmul((string) $definition['price'], '0.65', 2),
                    'weight' => $definition['weight'],
                    'is_active' => 1,
                    'sort_order' => 1,
                ]
            );

            // Vendor-scoped pricing: the vendor's own regular price (may
            // differ from the variant's own "list" price — deliberately
            // 5% below it to model a vendor promo) plus a wholesale tier,
            // matching PricingSeeder's REGULAR/WHOLESALE convention.
            $regular = bcmul((string) $definition['price'], '0.95', 2);
            $wholesale = bcmul($regular, '0.90', 2);

            foreach (
                [
                    ['type' => ProductPriceType::REGULAR, 'price' => $regular, 'min' => 1],
                    ['type' => ProductPriceType::WHOLESALE, 'price' => $wholesale, 'min' => 10],
                ] as $tier
            ) {
                $priceRow = ProductPrice::withoutGlobalScopes()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'variant_id' => $variant->id,
                        'vendor_id' => $vendor->id,
                        'type' => $tier['type']->value,
                        'min_quantity' => $tier['min'],
                    ],
                    [
                        'price' => $tier['price'],
                        'start_at' => null,
                        'end_at' => null,
                    ]
                );
                if ($priceRow->wasRecentlyCreated) {
                    $pricesCreated++;
                }
            }

            // Stock in every tenant location (InventorySeeder only stocks
            // the primary warehouse) so a fulfillment/shipping flow can
            // plausibly draw from more than one location.
            foreach ($locations as $code => $location) {
                $onHand = $code === 'CAI-WH' ? 60 : 20;
                $balance = InventoryBalance::withoutGlobalScopes()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'variant_id' => $variant->id,
                        'location_id' => $location->id,
                    ],
                    [
                        'on_hand' => $onHand,
                        'reserved' => 0,
                        'low_stock_threshold' => 5,
                    ]
                );
                if ($balance->wasRecentlyCreated) {
                    $balancesCreated++;
                }
            }

            $existed ? null : $productsCreated++;
        }

        $this->seedStatistics('ShowcaseCatalogSeeder', [
            'Tenant' => $tenant->code,
            'Vendor' => $vendor->slug,
            'Tenant-vendor link status' => $link->status->name,
            'Showcase products created' => $productsCreated,
            'Showcase price rows created' => $pricesCreated,
            'Showcase inventory balances created' => $balancesCreated,
        ]);
    }

    /**
     * The vendor must be APPROVED on the showcase tenant for every
     * downstream vendor-scoped row (orders, commission, settlement, ...) to
     * make sense. `TenantVendorSeeder`'s cross-listing onto TEN001 is
     * probabilistic (hash-bucketed), so this seeder guarantees the one pair
     * the whole showcase depends on regardless of that hash outcome.
     */
    private function ensureApprovedLink(Tenant $tenant, Vendor $vendor): TenantVendor
    {
        $link = TenantVendor::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('vendor_id', $vendor->id)->first();
        $alreadyApproved = $link !== null && $link->status === TenantVendorStatus::APPROVED;

        $link = TenantVendor::withoutGlobalScopes()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id],
            [
                'status' => TenantVendorStatus::APPROVED,
                'commission_percentage' => '12.00',
                'notes' => 'Vendor showcase anchor — approved for the full-lifecycle demo scenario.',
                'approved_by_type' => TenantVendorActorType::SYSTEM,
                'approved_at' => Carbon::now()->subDays(60),
                'first_approved_by_type' => TenantVendorActorType::SYSTEM,
                'first_approved_at' => Carbon::now()->subDays(60),
            ]
        );

        // Append-only audit trail (DATA-003) — one row per real transition.
        // Only append on the first approval, so re-running this seeder never
        // duplicates history for a link that was already approved.
        if (! $alreadyApproved) {
            TenantVendorTransition::query()->create([
                'tenant_vendor_id' => $link->id,
                'tenant_id' => $tenant->id,
                'vendor_id' => $vendor->id,
                'from_status' => null,
                'to_status' => TenantVendorStatus::APPROVED,
                'actor_type' => TenantVendorActorType::SYSTEM,
                'actor_id' => null,
                'reason' => 'Vendor showcase anchor — seeded as approved for the full-lifecycle demo scenario.',
            ]);
        }

        return $link;
    }

    /**
     * @return list<array{
     *     brand: string,
     *     categories: list<string>,
     *     is_featured: bool,
     *     weight: float,
     *     price: string,
     *     sku: string,
     *     slug: string,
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
                'brand' => 'Omr Cotton',
                'categories' => ['innerwear'],
                'is_featured' => false,
                'weight' => 0.2,
                'price' => '220.00',
                'sku' => self::SKU_PREFIX.'BRIEF-1409',
                'slug' => 'mens-inner-brief-gil-1409',
                'name:en' => 'Gil Men\'s Inner Brief 1409',
                'description:en' => 'Cotton men\'s inner brief from the store\'s innerwear line.',
                'name:ar' => 'سليب رجالي داخلي 1409 - جيل',
                'description:ar' => 'سليب داخلي رجالي قطني من تشكيلة الملابس الداخلية.',
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-14.png',
            ],
            [
                'brand' => 'Omr Cotton',
                'categories' => ['innerwear'],
                'is_featured' => false,
                'weight' => 0.15,
                'price' => '85.00',
                'sku' => self::SKU_PREFIX.'SET-1735',
                'slug' => 'girls-inner-set-kross-1735',
                'name:en' => 'Kross Girls\' Hot-Short Inner Set 1735',
                'description:en' => 'Cotton girls\' inner hot-short set for everyday comfort.',
                'name:ar' => 'طقم داخلي بناتي هوت شورت كروس 1735',
                'description:ar' => 'طقم داخلي بناتي قطني هوت شورت للراحة اليومية.',
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-15.jpg',
            ],
            [
                'brand' => 'Tawheed & Nour House',
                'categories' => ['beds'],
                'is_featured' => true,
                'weight' => 120.0,
                'price' => '40676.00',
                'sku' => self::SKU_PREFIX.'BEDROOM-4P',
                'slug' => 'italian-mdf-bedroom-4-pieces-gray',
                'name:en' => 'Italian MDF 4-Piece Bedroom Set — Gray',
                'description:en' => 'Four-piece Italian MDF bedroom in gray from the store\'s own furniture line.',
                'name:ar' => 'غرفة نوم MDF إيطالي 4 قطع رمادي',
                'description:ar' => 'غرفة نوم إيطالي من الـ MDF بأربعة قطع بلون رمادي من خط الأثاث الخاص بالمتجر.',
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-16.png',
            ],
            [
                'brand' => 'Luxsell',
                'categories' => ['space-heaters'],
                'is_featured' => false,
                'weight' => 3.2,
                'price' => '955.00',
                'sku' => self::SKU_PREFIX.'FAN-LX6331',
                'slug' => 'luxsell-fan-heater-2000w-lx-6331',
                'name:en' => 'Luxsell Fan Heater 2000W LX-6331',
                'description:en' => 'Electric fan heater delivering 2000W of instant warm airflow.',
                'name:ar' => 'دفاية كهربائية مروحة لوكسيل 2000 وات موديل LX-6331',
                'description:ar' => 'دفاية كهربائية مروحة بتدفق هواء دافئ فوري بقدرة 2000 وات.',
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-17.jpg',
            ],
            [
                'brand' => 'Beauty',
                'categories' => ['space-heaters'],
                'is_featured' => true,
                'weight' => 5.5,
                'price' => '3160.00',
                'sku' => self::SKU_PREFIX.'HEAT-MVR1800',
                'slug' => 'beauty-electric-heater-1800w-mvr-1800bl',
                'name:en' => 'Beauty Electric Heater 1800W MVR-1800 BL',
                'description:en' => 'Beauty 1800W electric heater for fast, even room heating.',
                'name:ar' => 'دفاية كهربائية بيورتي 1800 وات موديل MVR-1800 BL',
                'description:ar' => 'دفاية كهربائية بيورتي بقدرة 1800 وات لتدفئة سريعة ومتساوية للغرفة.',
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/product-18.jpg',
            ],
        ];
    }
}
