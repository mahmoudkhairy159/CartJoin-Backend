<?php

declare(strict_types=1);

namespace Modules\Category\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Category\App\Models\Category;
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

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id']);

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
            // --- Level 1: Electronics ---
            [
                'parent' => null,
                'slug:en' => 'electronics',
                'name:en' => 'Electronics',
                'description:en' => 'Phones, computers, TVs, audio and smart devices.',
                'name:ar' => 'الإلكترونيات',
                'description:ar' => 'الهواتف والحواسيب والتلفزيونات والصوتيات والأجهزة الذكية.',
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'parent' => 'electronics',
                'slug:en' => 'mobile-phones',
                'name:en' => 'Mobile Phones',
                'description:en' => 'Smartphones, feature phones and accessories.',
                'name:ar' => 'الهواتف المحمولة',
                'description:ar' => 'الهواتف الذكية والعادية وملحقاتها.',
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'parent' => 'mobile-phones',
                'slug:en' => 'smartphones',
                'name:en' => 'Smartphones',
                'description:en' => 'Flagship and mid-range smartphones from all major brands.',
                'name:ar' => 'الهواتف الذكية',
                'description:ar' => 'هواتف ذكية رائدة ومتوسطة من جميع العلامات الكبرى.',
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'parent' => 'mobile-phones',
                'slug:en' => 'phone-accessories',
                'name:en' => 'Phone Accessories',
                'description:en' => 'Cases, chargers, screen protectors and mounts.',
                'name:ar' => 'ملحقات الهواتف',
                'description:ar' => 'الأغطية والشواحن وواقيات الشاشة والحوامل.',
                'sort_order' => 2,
                'is_active' => 1,
            ],
            [
                'parent' => 'electronics',
                'slug:en' => 'laptops-computers',
                'name:en' => 'Laptops & Computers',
                'description:en' => 'Laptops, desktops, monitors and peripherals.',
                'name:ar' => 'الحواسيب المحمولة والثابتة',
                'description:ar' => 'لابتوبات وأجهزة مكتبية وشاشات وملحقات.',
                'sort_order' => 2,
                'is_active' => 1,
            ],
            [
                'parent' => 'electronics',
                'slug:en' => 'tv-home-entertainment',
                'name:en' => 'TV & Home Entertainment',
                'description:en' => 'Televisions, soundbars and streaming devices.',
                'name:ar' => 'التلفزيونات والترفيه المنزلي',
                'description:ar' => 'التلفزيونات وأجهزة الصوت وأجهزة البث.',
                'sort_order' => 3,
                'is_active' => 1,
            ],
            [
                'parent' => 'electronics',
                'slug:en' => 'audio-devices',
                'name:en' => 'Audio Devices',
                'description:en' => 'Headphones, earbuds, speakers and turntables.',
                'name:ar' => 'أجهزة الصوت',
                'description:ar' => 'سماعات الرأس واللاسلكية ومكبرات الصوت ومشغلات الأسطوانات.',
                'sort_order' => 4,
                'is_active' => 1,
            ],
            [
                'parent' => 'electronics',
                'slug:en' => 'smart-home',
                'name:en' => 'Smart Home',
                'description:en' => 'Smart speakers, cameras, lighting and sensors.',
                'name:ar' => 'المنزل الذكي',
                'description:ar' => 'مكبرات صوت ذكية وكاميرات وإضاءة وحساسات.',
                'sort_order' => 5,
                'is_active' => 1,
            ],

            // --- Level 1: Fashion ---
            [
                'parent' => null,
                'slug:en' => 'fashion',
                'name:en' => 'Fashion',
                'description:en' => 'Clothing, footwear and accessories for everyone.',
                'name:ar' => 'الأزياء',
                'description:ar' => 'ملابس وأحذية وإكسسوارات للجميع.',
                'sort_order' => 2,
                'is_active' => 1,
            ],
            [
                'parent' => 'fashion',
                'slug:en' => 'mens-clothing',
                'name:en' => "Men's Clothing",
                'description:en' => 'Shirts, trousers, outerwear and suits.',
                'name:ar' => 'ملابس الرجال',
                'description:ar' => 'قمصان وبناطيل وملابس خارجية وبدلات.',
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'parent' => 'fashion',
                'slug:en' => 'womens-clothing',
                'name:en' => "Women's Clothing",
                'description:en' => 'Dresses, tops, skirts and outerwear.',
                'name:ar' => 'ملابس النساء',
                'description:ar' => 'فساتين وبلوزات وتنانير وملابس خارجية.',
                'sort_order' => 2,
                'is_active' => 1,
            ],
            [
                'parent' => 'fashion',
                'slug:en' => 'shoes-footwear',
                'name:en' => 'Shoes & Footwear',
                'description:en' => 'Sneakers, boots, sandals and formal shoes.',
                'name:ar' => 'الأحذية',
                'description:ar' => 'أحذية رياضية وبوتان وصنادل وأحذية رسمية.',
                'sort_order' => 3,
                'is_active' => 1,
            ],
            [
                'parent' => 'shoes-footwear',
                'slug:en' => 'sneakers',
                'name:en' => 'Sneakers',
                'description:en' => 'Running, training and lifestyle sneakers.',
                'name:ar' => 'الأحذية الرياضية',
                'description:ar' => 'أحذية الجري والتدريب والاستخدام اليومي.',
                'sort_order' => 1,
                'is_active' => 1,
            ],

            // --- Level 1: Home & Kitchen ---
            [
                'parent' => null,
                'slug:en' => 'home-kitchen',
                'name:en' => 'Home & Kitchen',
                'description:en' => 'Furniture, appliances, cookware and décor.',
                'name:ar' => 'المنزل والمطبخ',
                'description:ar' => 'أثاث وأجهزة وأدوات طهي وديكور.',
                'sort_order' => 3,
                'is_active' => 1,
            ],
            [
                'parent' => 'home-kitchen',
                'slug:en' => 'home-appliances',
                'name:en' => 'Home Appliances',
                'description:en' => 'Refrigerators, washers, vacuums and small appliances.',
                'name:ar' => 'الأجهزة المنزلية',
                'description:ar' => 'ثلاجات وغسالات ومكانس وأجهزة صغيرة.',
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'parent' => 'home-kitchen',
                'slug:en' => 'kitchen-dining',
                'name:en' => 'Kitchen & Dining',
                'description:en' => 'Cookware, tableware and kitchen tools.',
                'name:ar' => 'المطبخ والطعام',
                'description:ar' => 'أدوات الطهي وأدوات المائدة ومستلزمات المطبخ.',
                'sort_order' => 2,
                'is_active' => 1,
            ],
            [
                'parent' => 'home-kitchen',
                'slug:en' => 'furniture',
                'name:en' => 'Furniture',
                'description:en' => 'Sofas, beds, tables and storage.',
                'name:ar' => 'الأثاث',
                'description:ar' => 'أرائك وأسرّة وطاولات ووحدات تخزين.',
                'sort_order' => 3,
                'is_active' => 1,
            ],

            // --- Level 1: Beauty & Personal Care ---
            [
                'parent' => null,
                'slug:en' => 'beauty-personal-care',
                'name:en' => 'Beauty & Personal Care',
                'description:en' => 'Skincare, makeup, fragrance and grooming.',
                'name:ar' => 'الجمال والعناية الشخصية',
                'description:ar' => 'العناية بالبشرة والمكياج والعطور والعناية الشخصية.',
                'sort_order' => 4,
                'is_active' => 1,
            ],
            [
                'parent' => 'beauty-personal-care',
                'slug:en' => 'skincare',
                'name:en' => 'Skincare',
                'description:en' => 'Cleansers, moisturizers, serums and sunscreens.',
                'name:ar' => 'العناية بالبشرة',
                'description:ar' => 'منظفات ومرطبات وسيرومات وواقيات شمس.',
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'parent' => 'beauty-personal-care',
                'slug:en' => 'makeup',
                'name:en' => 'Makeup',
                'description:en' => 'Foundation, lipstick, mascara and palettes.',
                'name:ar' => 'المكياج',
                'description:ar' => 'كريم أساس وأحمر شفاه ومسكارا وبالات ظلال.',
                'sort_order' => 2,
                'is_active' => 1,
            ],
            [
                'parent' => 'beauty-personal-care',
                'slug:en' => 'fragrances',
                'name:en' => 'Fragrances',
                'description:en' => 'Eau de parfum, cologne and body mists.',
                'name:ar' => 'العطور',
                'description:ar' => 'عطور وكولونيا وبخاخات الجسم.',
                'sort_order' => 3,
                'is_active' => 1,
            ],

            // --- Level 1: Sports & Outdoors ---
            [
                'parent' => null,
                'slug:en' => 'sports-outdoors',
                'name:en' => 'Sports & Outdoors',
                'description:en' => 'Exercise gear, outdoor equipment and sportswear.',
                'name:ar' => 'الرياضة والأنشطة الخارجية',
                'description:ar' => 'مستلزمات التمارين ومعدات الأنشطة الخارجية والملابس الرياضية.',
                'sort_order' => 5,
                'is_active' => 1,
            ],
            [
                'parent' => 'sports-outdoors',
                'slug:en' => 'exercise-fitness',
                'name:en' => 'Exercise & Fitness',
                'description:en' => 'Home gym equipment, yoga and activewear.',
                'name:ar' => 'التمارين واللياقة',
                'description:ar' => 'معدات الجيم المنزلي واليوغا وملابس الرياضة.',
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'parent' => 'sports-outdoors',
                'slug:en' => 'outdoor-gear',
                'name:en' => 'Outdoor Gear',
                'description:en' => 'Camping, hiking and cycling equipment.',
                'name:ar' => 'معدات الأنشطة الخارجية',
                'description:ar' => 'معدات التخييم والتنزه وركوب الدراجات.',
                'sort_order' => 2,
                'is_active' => 1,
            ],

            // --- Level 1: Toys & Games ---
            [
                'parent' => null,
                'slug:en' => 'toys-games',
                'name:en' => 'Toys & Games',
                'description:en' => 'Toys, board games, puzzles and video games.',
                'name:ar' => 'الألعاب',
                'description:ar' => 'ألعاب وألعاب طاولة وبازل وألعاب فيديو.',
                'sort_order' => 6,
                'is_active' => 1,
            ],
            [
                'parent' => 'toys-games',
                'slug:en' => 'video-games',
                'name:en' => 'Video Games',
                'description:en' => 'Consoles, games and gaming accessories.',
                'name:ar' => 'ألعاب الفيديو',
                'description:ar' => 'أجهزة وألعاب وملحقات الألعاب الإلكترونية.',
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'parent' => 'toys-games',
                'slug:en' => 'board-games-puzzles',
                'name:en' => 'Board Games & Puzzles',
                'description:en' => 'Family board games, card games and jigsaw puzzles.',
                'name:ar' => 'ألعاب الطاولة والبازل',
                'description:ar' => 'ألعاب طاولة عائلية وألعاب ورق وبازل.',
                'sort_order' => 2,
                'is_active' => 1,
            ],

            // --- Level 1: Grocery ---
            [
                'parent' => null,
                'slug:en' => 'grocery',
                'name:en' => 'Grocery',
                'description:en' => 'Food, beverages and household essentials.',
                'name:ar' => 'البقالة',
                'description:ar' => 'أطعمة ومشروبات ومستلزمات منزلية أساسية.',
                'sort_order' => 7,
                'is_active' => 1,
            ],
            [
                'parent' => 'grocery',
                'slug:en' => 'coffee-tea',
                'name:en' => 'Coffee & Tea',
                'description:en' => 'Whole bean, ground coffee, tea bags and loose leaf.',
                'name:ar' => 'القهوة والشاي',
                'description:ar' => 'قهوة حبوب ومطحونة وأكياس شاي وشاي سائب.',
                'sort_order' => 1,
                'is_active' => 1,
            ],
            [
                'parent' => 'grocery',
                'slug:en' => 'snacks',
                'name:en' => 'Snacks',
                'description:en' => 'Chips, chocolate, nuts and healthy snacks.',
                'name:ar' => 'الوجبات الخفيفة',
                'description:ar' => 'شيبس وشوكولاتة ومكسرات ووجبات خفيفة صحية.',
                'sort_order' => 2,
                'is_active' => 1,
            ],
        ];
    }
}
