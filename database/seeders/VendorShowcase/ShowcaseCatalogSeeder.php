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
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorActorType;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\TenantVendorTransition;
use Modules\Vendor\App\Models\Vendor;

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
 * - Tenant: `TEN001` (Northstar Marketplace) — one of `TenantVendorSeeder`'s 3
 *   designated multi-vendor marketplace tenants.
 * - Vendor: `nile-supplies` (the first vendor `VendorSeeder` creates, and
 *   the same vendor `VendorAdminSeeder` anchors its owner/staff accounts
 *   `vendor.owner@example.com` / `vendor.staff@example.com` to).
 */
class ShowcaseCatalogSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public const TENANT_CODE = 'TEN001';

    public const VENDOR_SLUG = 'nile-supplies';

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
                'brand' => 'Sony',
                'categories' => ['audio-devices'],
                'is_featured' => true,
                'weight' => 0.29,
                'price' => '299.00',
                'sku' => self::SKU_PREFIX.'BT-SPEAKER',
                'slug' => 'nile-supplies-portable-bluetooth-speaker',
                'name:en' => 'Nile Supplies Portable Bluetooth Speaker',
                'description:en' => 'Vendor-fulfilled portable speaker with 20-hour battery and IPX7 water resistance.',
                'name:ar' => 'سماعة بلوتوث محمولة من نايل سبلايز',
                'description:ar' => 'سماعة محمولة يوفرها البائع ببطارية تدوم 20 ساعة ومقاومة للماء IPX7.',
            ],
            [
                'brand' => 'Nike',
                'categories' => ['sneakers'],
                'is_featured' => true,
                'weight' => 0.42,
                'price' => '145.00',
                'sku' => self::SKU_PREFIX.'RUN-SHOE',
                'slug' => 'nile-supplies-runner-pro-sneaker',
                'name:en' => 'Nile Supplies Runner Pro Sneaker',
                'description:en' => 'Vendor-fulfilled running shoe with breathable mesh upper and cushioned midsole.',
                'name:ar' => 'حذاء رياضي رانر برو من نايل سبلايز',
                'description:ar' => 'حذاء جري يوفره البائع بجزء علوي شبكي قابل للتنفس ونعل أوسط مبطن.',
            ],
            [
                'brand' => 'Dyson',
                'categories' => ['home-appliances'],
                'is_featured' => false,
                'weight' => 1.8,
                'price' => '189.00',
                'sku' => self::SKU_PREFIX.'AIR-FAN',
                'slug' => 'nile-supplies-bladeless-tower-fan',
                'name:en' => 'Nile Supplies Bladeless Tower Fan',
                'description:en' => 'Vendor-fulfilled bladeless tower fan with 10 airflow settings and remote control.',
                'name:ar' => 'مروحة برجية بدون شفرات من نايل سبلايز',
                'description:ar' => 'مروحة برجية يوفرها البائع بعشرة إعدادات لتدفق الهواء وجهاز تحكم عن بعد.',
            ],
            [
                'brand' => 'Samsung',
                'categories' => ['tv-home-entertainment'],
                'is_featured' => false,
                'weight' => 0.62,
                'price' => '89.00',
                'sku' => self::SKU_PREFIX.'SOUNDBAR-MINI',
                'slug' => 'nile-supplies-compact-soundbar',
                'name:en' => 'Nile Supplies Compact Soundbar',
                'description:en' => 'Vendor-fulfilled compact soundbar with Bluetooth streaming and built-in subwoofer.',
                'name:ar' => 'ساوند بار مدمج من نايل سبلايز',
                'description:ar' => 'ساوند بار مدمج يوفره البائع ببث بلوتوث ومكبر جهير مدمج.',
            ],
            [
                'brand' => 'IKEA',
                'categories' => ['furniture'],
                'is_featured' => false,
                'weight' => 12.5,
                'price' => '129.00',
                'sku' => self::SKU_PREFIX.'DESK-ORGANIZER',
                'slug' => 'nile-supplies-desk-organizer-shelf',
                'name:en' => 'Nile Supplies Desk Organizer Shelf',
                'description:en' => 'Vendor-fulfilled modular desk shelf for monitor risers and cable management.',
                'name:ar' => 'رف تنظيم مكتب من نايل سبلايز',
                'description:ar' => 'رف مكتب معياري يوفره البائع لرفع الشاشة وإدارة الكابلات.',
            ],
        ];
    }
}
