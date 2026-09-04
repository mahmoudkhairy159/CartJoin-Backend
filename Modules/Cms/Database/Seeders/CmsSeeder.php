<?php

declare(strict_types=1);

namespace Modules\Cms\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Models\NavigationMenu;
use Modules\Cms\App\Models\NavigationMenuItem;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Tenant\App\Models\Tenant;

/**
 * Egyptian storefront CMS: About / Privacy / Terms (EN+AR) + header nav.
 */
class CmsSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $tenants = Tenant::query()->limit(10)->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('CmsSeeder: no tenants — run TenantSeeder first.');

            return;
        }

        $pages = 0;
        $menus = 0;

        foreach ($tenants as $tenant) {
            foreach ($this->pageDefinitions() as $sort => $pageDef) {
                $page = CmsPage::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->where('slug', $pageDef['slug'])
                    ->first();

                if ($page === null) {
                    $page = new CmsPage;
                    $page->tenant_id = $tenant->id;
                    $page->slug = $pageDef['slug'];
                    $pages++;
                }

                $page->status = CmsPageStatus::PUBLISHED;
                $page->published_at = $this->seedNow()->subDays(30);
                $page->sort_order = $sort + 1;

                // Per-locale slug is NOT in translatedAttributes (canonical
                // cms_pages.slug must stay on the parent), so set it on the
                // translation model directly — the column is NOT NULL.
                $en = $page->translateOrNew('en');
                $en->title = $pageDef['title:en'];
                $en->slug = $pageDef['slug'];
                $en->content = $pageDef['content:en'];
                $en->meta_title = $pageDef['title:en'].' | Egypt Store';
                $en->meta_description = $pageDef['meta:en'];

                $ar = $page->translateOrNew('ar');
                $ar->title = $pageDef['title:ar'];
                $ar->slug = $pageDef['slug'].'-ar';
                $ar->content = $pageDef['content:ar'];
                $ar->meta_title = $pageDef['title:ar'].' | متجر مصر';
                $ar->meta_description = $pageDef['meta:ar'];

                $page->save();
            }

            $menu = NavigationMenu::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('location', 'header')
                ->first();

            if ($menu === null) {
                $menu = new NavigationMenu;
                $menu->tenant_id = $tenant->id;
                $menu->location = 'header';
                $menus++;
            }

            $menu->is_active = 1;
            $menu->translateOrNew('en')->name = 'Main Header';
            $menu->translateOrNew('en')->slug = 'main-header';
            $menu->translateOrNew('ar')->name = 'القائمة الرئيسية';
            $menu->translateOrNew('ar')->slug = 'main-header-ar';
            $menu->save();

            $items = [
                ['label' => 'Home / الرئيسية', 'url' => '/', 'sort' => 1],
                ['label' => 'About / من نحن', 'url' => '/pages/about-us', 'sort' => 2],
                ['label' => 'Privacy / الخصوصية', 'url' => '/pages/privacy-policy', 'sort' => 3],
                ['label' => 'Terms / الشروط', 'url' => '/pages/terms-of-service', 'sort' => 4],
            ];

            foreach ($items as $itemDef) {
                NavigationMenuItem::query()->firstOrCreate(
                    [
                        'navigation_menu_id' => $menu->id,
                        'url' => $itemDef['url'],
                    ],
                    [
                        'parent_id' => null,
                        'label' => $itemDef['label'],
                        'entity_type' => null,
                        'entity_id' => null,
                        'sort_order' => $itemDef['sort'],
                        'target' => '_self',
                        'is_active' => 1,
                    ]
                );
            }
        }

        $this->seedStatistics('CmsSeeder', [
            'Tenants (capped at 10)' => $tenants->count(),
            'Pages touched' => $pages,
            'Menus touched' => $menus,
            'Pages in DB' => CmsPage::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @return list<array<string, string>>
     */
    private function pageDefinitions(): array
    {
        return [
            [
                'slug' => 'about-us',
                'title:en' => 'About Us',
                'title:ar' => 'من نحن',
                'content:en' => '<p>We are an Egyptian e-commerce retailer serving Cairo, Giza, Alexandria and nationwide delivery with cash on delivery and local payment methods (Fawry, Meeza, cards).</p>',
                'content:ar' => '<p>نحن متجر إلكتروني مصري نخدم القاهرة والجيزة والإسكندرية والتوصيل لجميع المحافظات مع الدفع عند الاستلام ووسائل الدفع المحلية (فوري، ميزة، البطاقات).</p>',
                'meta:en' => 'Learn about our Egyptian online store and nationwide delivery.',
                'meta:ar' => 'تعرف على متجرنا الإلكتروني في مصر وخدمة التوصيل لجميع المحافظات.',
            ],
            [
                'slug' => 'privacy-policy',
                'title:en' => 'Privacy Policy',
                'title:ar' => 'سياسة الخصوصية',
                'content:en' => '<p>We process personal data in line with Egyptian Personal Data Protection Law No. 151 of 2020. Contact our DPO at privacy@seed.test.</p>',
                'content:ar' => '<p>نعالج البيانات الشخصية وفق قانون حماية البيانات الشخصية المصري رقم ١٥١ لسنة ٢٠٢٠. تواصل مع مسؤول حماية البيانات على privacy@seed.test.</p>',
                'meta:en' => 'Privacy policy under Egyptian PDPL 151/2020.',
                'meta:ar' => 'سياسة الخصوصية وفق قانون حماية البيانات الشخصية ١٥١/٢٠٢٠.',
            ],
            [
                'slug' => 'terms-of-service',
                'title:en' => 'Terms of Service',
                'title:ar' => 'الشروط والأحكام',
                'content:en' => '<p>Orders are fulfilled from Egypt warehouses. Returns accepted within 14 days for unused items in original packaging, subject to consumer protection rules.</p>',
                'content:ar' => '<p>يتم تنفيذ الطلبات من مستودعات داخل مصر. يُقبل الإرجاع خلال ١٤ يوماً للمنتجات غير المستخدمة وبعبواتها الأصلية وفق قواعد حماية المستهلك.</p>',
                'meta:en' => 'Terms for shopping on our Egyptian storefront.',
                'meta:ar' => 'شروط التسوق عبر متجرنا الإلكتروني في مصر.',
            ],
        ];
    }
}
