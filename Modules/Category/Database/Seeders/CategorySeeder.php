<?php

declare(strict_types=1);

namespace Modules\Category\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Category\App\Models\Category;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Tenant\App\Models\Tenant;

/**
 * Seeds a realistic e-commerce category tree (up to 3 levels) for every demo
 * tenant (EN + AR), mirroring the taxonomy used by large marketplaces
 * (Electronics → Mobile Phones → Smartphones, Fashion → Men's Shoes, …).
 *
 * Slugs are client-style kebab-case and unique per (tenant, locale) as the
 * category contract requires. Depth stays ≤ 3 levels, well under the
 * 5-level cap enforced by CategoryService.
 *
 * Idempotent by (tenant_id, en.slug). Requires TenantSeeder.
 */
class CategorySeeder extends Seeder
{
    use ReportsSeederStatistics;

    private const DEMO_CATEGORY_ARTWORK = [
        'home-appliances' => 'home-appliances.webp',
        'home-furniture' => 'home-furniture.webp',
        'clothing-footwear' => 'clothing-footwear.webp',
    ];

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id', 'code']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('CategorySeeder: no tenants found — run TenantSeeder first.');

            return;
        }

        $created = 0;
        $updated = 0;

        foreach ($tenants as $tenant) {
            // tenant_id => en.slug => category id, for parent linking.
            $bySlug = [];

            foreach ($this->categoryTree() as $definition) {
                $parentSlug = $definition['parent'];

                $category = Category::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->whereHas('translations', function ($query) use ($definition): void {
                        $query->where('locale', 'en')
                            ->where('slug', $definition['slug:en']);
                    })
                    ->first();

                $existed = $category !== null;

                if ($category === null) {
                    $category = new Category;
                    $category->tenant_id = $tenant->id;
                }

                $category->parent_id = $parentSlug === null ? null : ($bySlug[$parentSlug] ?? null);
                $category->sort_order = $definition['sort_order'];
                $category->is_active = $definition['is_active'];

                $artwork = self::DEMO_CATEGORY_ARTWORK[$definition['slug:en']] ?? null;
                if ($tenant->code === 'TEN001' && $artwork !== null && blank($category->image)) {
                    $category->image = url('seed/tawheed-w-nour/categories/'.$artwork);
                }

                $category->translateOrNew('en')->name = $definition['name:en'];
                $category->translateOrNew('en')->slug = $definition['slug:en'];
                $category->translateOrNew('en')->meta_title = $definition['name:en'];
                $category->translateOrNew('en')->description = $definition['description:en'];
                $category->translateOrNew('ar')->name = $definition['name:ar'];
                $category->translateOrNew('ar')->slug = $definition['slug:en'].'-ar';
                $category->translateOrNew('ar')->meta_title = $definition['name:ar'];
                $category->translateOrNew('ar')->description = $definition['description:ar'];
                $category->save();

                $bySlug[$definition['slug:en']] = $category->id;

                $existed ? $updated++ : $created++;
            }
        }

        $this->seedStatistics('CategorySeeder', [
            'Tenants seeded' => $tenants->count(),
            'Categories created' => $created,
            'Categories updated' => $updated,
            'Categories in database' => Category::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * A marketplace-style adjacency list: `parent` references the en slug of
     * another definition (null = root). Definitions must be ordered so a
     * parent always precedes its children.
     *
     * @return list<array{
     *     parent: string|null,
     *     slug:en: string,
     *     name:en: string,
     *     description:en: string,
     *     name:ar: string,
     *     description:ar: string,
     *     sort_order: int,
     *     is_active: int
     * }>
     */
    private function categoryTree(): array
    {
        return [
            // --- Level 1: Home appliances ---
            [
                'parent' => null,
                'slug:en' => 'home-appliances',
                'name:en' => 'Home Appliances',
                'description:en' => 'Water heaters, room heaters, refrigerators and freezers.',
                'name:ar' => 'أجهزة كهربائية',
                'description:ar' => 'سخانات ودفايات وثلاجات وديب فريزر.',
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'parent' => 'home-appliances',
                'slug:en' => 'water-heaters',
                'name:en' => 'Water Heaters',
                'description:en' => 'Instant digital and gas water heaters.',
                'name:ar' => 'السخانات غاز وكهرباء',
                'description:ar' => 'سخانات فورية ديجيتال وسخانات غاز.',
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'parent' => 'home-appliances',
                'slug:en' => 'space-heaters',
                'name:en' => 'Room Heaters',
                'description:en' => 'Quartz-candle and fan electric heaters.',
                'name:ar' => 'الدفايات',
                'description:ar' => 'دفايات كهربائية شموع كوارتز ومروحة.',
                'sort_order' => 2,
                'is_active' => 1,
            ],
            [
                'parent' => 'home-appliances',
                'slug:en' => 'refrigerators-freezers',
                'name:en' => 'Refrigerators & Freezers',
                'description:en' => 'No-frost refrigerators and deep freezers.',
                'name:ar' => 'الثلاجات و الديب فريزر',
                'description:ar' => 'ثلاجات نوفروست وديب فريزر.',
                'sort_order' => 3,
                'is_active' => 1,
            ],
            // --- Level 1: Home furniture ---
            [
                'parent' => null,
                'slug:en' => 'home-furniture',
                'name:en' => 'Home Furniture',
                'description:en' => 'Bedrooms, cabinets, living pieces and storage units.',
                'name:ar' => 'أثاث منزلي',
                'description:ar' => 'غرف نوم ودواليب وقطع معيشة ووحدات تخزين.',
                'sort_order' => 2,
                'is_active' => 1,
            ],
            [
                'parent' => 'home-furniture',
                'slug:en' => 'tables-tv-units',
                'name:en' => 'Tables & TV Units',
                'description:en' => 'Coffee tables, TV units and dining tables.',
                'name:ar' => 'ترابيزات',
                'description:ar' => 'ترابيزات قهوة ووحدات تلفزيون وترابيزات سفرة.',
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'parent' => 'home-furniture',
                'slug:en' => 'bookcases',
                'name:en' => 'Bookcases',
                'description:en' => 'Display and storage bookcases.',
                'name:ar' => 'مكتبة',
                'description:ar' => 'مكتبات عرض وتخزين.',
                'sort_order' => 2,
                'is_active' => 1,
            ],
            [
                'parent' => 'home-furniture',
                'slug:en' => 'shoe-cabinets',
                'name:en' => 'Shoe Cabinets',
                'description:en' => 'Entrance shoe organizers.',
                'name:ar' => 'جزامة',
                'description:ar' => 'جزامات تنظيم الأحذية.',
                'sort_order' => 3,
                'is_active' => 1,
            ],
            [
                'parent' => 'home-furniture',
                'slug:en' => 'dressers-nightstands',
                'name:en' => 'Dressers & Nightstands',
                'description:en' => 'Drawer units and bedside cabinets.',
                'name:ar' => 'كومودينو',
                'description:ar' => 'وحدات أدراج وكومودينو.',
                'sort_order' => 4,
                'is_active' => 1,
            ],
            [
                'parent' => 'home-furniture',
                'slug:en' => 'wardrobes',
                'name:en' => 'Wardrobes',
                'description:en' => 'Multi-door clothes wardrobes.',
                'name:ar' => 'دولاب',
                'description:ar' => 'دواليب ملابس بضلف متعددة.',
                'sort_order' => 5,
                'is_active' => 1,
            ],
            [
                'parent' => 'home-furniture',
                'slug:en' => 'beds',
                'name:en' => 'Beds',
                'description:en' => 'Upholstered and wooden beds.',
                'name:ar' => 'سرير',
                'description:ar' => 'أسرّة منجدة وخشب.',
                'sort_order' => 6,
                'is_active' => 1,
            ],
            [
                'parent' => 'home-furniture',
                'slug:en' => 'coffee-corners',
                'name:en' => 'Coffee Corners',
                'description:en' => 'Compact coffee corner units.',
                'name:ar' => 'ركن قهوة',
                'description:ar' => 'أركان قهوة مدمجة.',
                'sort_order' => 7,
                'is_active' => 1,
            ],
            [
                'parent' => 'home-furniture',
                'slug:en' => 'display-niches',
                'name:en' => 'Display Niches',
                'description:en' => 'Shelved niches for décor pieces.',
                'name:ar' => 'نيش',
                'description:ar' => 'أنيش عرض للديكور.',
                'sort_order' => 8,
                'is_active' => 1,
            ],
            // --- Level 1: Clothing & footwear ---
            [
                'parent' => null,
                'slug:en' => 'clothing-footwear',
                'name:en' => 'Clothing & Footwear',
                'description:en' => 'Innerwear essentials and everyday slippers.',
                'name:ar' => 'ملابس ومحجوبات',
                'description:ar' => 'ملابس داخلية وشباشب يومية.',
                'sort_order' => 3,
                'is_active' => 1,
            ],
            [
                'parent' => 'clothing-footwear',
                'slug:en' => 'innerwear',
                'name:en' => 'Innerwear',
                'description:en' => 'Cotton base layers and winter innerwear.',
                'name:ar' => 'ملابس داخلية',
                'description:ar' => 'طبقات داخلية قطنية وشتوية.',
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'parent' => 'clothing-footwear',
                'slug:en' => 'slippers',
                'name:en' => 'Slippers',
                'description:en' => 'Medical and everyday slippers.',
                'name:ar' => 'شباشب',
                'description:ar' => 'شباشب طبية ويومية.',
                'sort_order' => 2,
                'is_active' => 1,
            ],
        ];
    }
}
