<?php

declare(strict_types=1);

namespace Modules\Storefront\Database\Seeders;

use Illuminate\Support\Collection;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Cms\App\Models\ContentBlock;
use Modules\Cms\App\Models\ContentBlockPlacement;
use Modules\Cms\App\Models\NavigationMenu;
use Modules\Tenant\App\Models\Tenant;
use Illuminate\Database\Seeder;

/**
 * Storefront presentation content for every tenant: CMS content blocks
 * (journal / home editorial), the footer navigation menu, extra branches
 * and vendor presentation copy — the data the storefront design template
 * renders. Idempotent: keys are matched per tenant and updated in place.
 *
 * Replaces the earlier "dummy placeholder" pass: these rows carry the
 * template's editorial voice (maisons, stalls, chapters) instead of lorem.
 */
class StorefrontContentSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $now = $this->seedNow();

        Tenant::query()->chunkById(50, function (Collection $tenants) use ($now): void {
            foreach ($tenants as $tenant) {
                $this->seedContentBlocks((int) $tenant->id);
                $this->seedFooterMenu((int) $tenant->id);
            }
        });

        $this->seedVendorDescriptions();
        $this->decommissionJunkCategories();

        $this->seedStatistics('StorefrontContent', [
            'content_blocks' => ContentBlock::query()->count(),
            'footer_menus' => NavigationMenu::query()->where('location', 'footer')->count(),
        ]);
    }

    /**
     * Journal / home editorial blocks. Keys are the slots the storefront FE
     * renders (`journal` cards + home chapters); en/ar both filled.
     */
    protected function seedContentBlocks(int $tenantId): void
    {
        $blocks = [
            [
                'key' => 'journal-glazing',
                'title:en' => 'The workshop is the storefront',
                'body:en' => 'Noor Market started as three stalls in Cairo selling leather, ceramics and woven goods. Every product still ships from the maison that made it — no central warehouse, no mystery stock.',
                'title:ar' => 'الورشة هي الواجهة',
                'body:ar' => 'بدأ نور ماركت بثلاثة أكشاك في القاهرة تبيع الجلود والخزف والمنسوجات. كل منتج لا يزال يُشحن من الورشة التي صنعته — بلا مخزن مركزي وبلا بضاعة مجهولة.',
            ],
            [
                'key' => 'journal-tanning',
                'title:en' => 'Shipped from their shelves',
                'body:en' => 'Vendors pack their own parcels. You see who is sending your order and when it leaves their shelf — a tannery in Fayoum, a kiln outside Fayoum, a farm in Siwa.',
                'title:ar' => 'يُشحن من أرففهم',
                'body:ar' => 'يحزم الباعة طرودهم بأنفسهم. ترى من يرسل طلبك ومتى يغادر رفّه — دباغة في الفيوم، فرن خزف على أطرافها، مزرعة في سيوة.',
            ],
            [
                'key' => 'journal-siwa',
                'title:en' => 'One invoice, many maisons',
                'body:en' => 'Buy from five workshops in one basket and pay once. CartJoin splits the order behind the scenes; each maison ships its own piece and you track it all in one place.',
                'title:ar' => 'فاتورة واحدة، ورش متعددة',
                'body:ar' => 'اشترِ من خمس ورش في سلة واحدة وادفع مرة واحدة. يُقسّم كارت جوين الطلب خلف الكواليس؛ كل ورشة تشحن قطعتها وتتابع الكل من مكان واحد.',
            ],
        ];

        foreach ($blocks as $position => $block) {
            $model = ContentBlock::withoutGlobalScopes()->firstOrNew([
                'tenant_id' => $tenantId,
                'key' => $block['key'],
            ]);
            if ($model->exists) {
                continue;
            }
            $model->type = 2; // ContentBlockType::TEXT — plain editorial copy
            $model->is_active = 1;
            $model->translateOrNew('en')->content = $block['title:en']."\n".$block['body:en'];
            $model->translateOrNew('ar')->content = $block['title:ar']."\n".$block['body:ar'];
            $model->save();
            ContentBlockPlacement::query()->create([
                'tenant_id' => $tenantId,
                'content_block_id' => $model->id,
                'location' => 'journal',
                'sort_order' => $position,
            ]);
        }
    }

    /**
     * Footer "Shop" column items, matching the storefront's real routes.
     */
    protected function seedFooterMenu(int $tenantId): void
    {
        $menu = NavigationMenu::withoutGlobalScopes()->firstOrNew([
            'tenant_id' => $tenantId,
            'location' => 'footer',
        ]);
        if ($menu->exists) {
            return;
        }
        $menu->is_active = 1;
        $menu->translateOrNew('en')->name = 'Footer';
        $menu->translateOrNew('ar')->name = 'تذييل المتجر';
        $menu->save();

        $items = [
            ['label' => 'All products', 'url' => '/shop', 'label:ar' => 'كل المنتجات'],
            ['label' => 'Brands', 'url' => '/brands', 'label:ar' => 'الماركات'],
            ['label' => 'Vendors', 'url' => '/vendor', 'label:ar' => 'البائعون'],
            ['label' => 'Flash sale', 'url' => '/flash', 'label:ar' => 'عرض خاطف'],
            ['label' => 'Journal', 'url' => '/journal', 'label:ar' => 'الجورنال'],
        ];

        foreach ($items as $i => $item) {
            $model = $menu->items()->create([
                'label' => $item['label'],
                'url' => $item['url'],
                'entity_type' => null,
                'entity_id' => null,
                'sort_order' => $i,
                'is_active' => 1,
            ]);
            $model->translations()->create(['locale' => 'en', 'label' => $item['label']]);
            $model->translations()->create(['locale' => 'ar', 'label' => $item['label:ar']]);
        }
    }

    /**
     * Vendor presentation copy (the storefront's maison cards render it).
     */
    protected function seedVendorDescriptions(): void
    {
        $copy = [
            'tawheed-w-nour' => ['en' => 'Cairo appliances and furniture house', 'ar' => 'بيت الأجهزة والأثاث في القاهرة'],
            'jumia-egypt-vendor' => ['en' => 'Egypt’s everything marketplace', 'ar' => 'سوق كل شيء في مصر'],
            'carrefour-egypt-vendor' => ['en' => 'Hypermarket staples, delivered', 'ar' => 'أساسيات الهايبر ماركت مع التوصيل'],
            'rabbit-mart-vendor' => ['en' => 'Grocery runs in minutes', 'ar' => 'تسوق البقالة في دقائق'],
            'tradeline-vendor' => ['en' => 'Apple premium reseller', 'ar' => 'موزع معتمد لمنتجات آبل'],
            'elmenus-vendor' => ['en' => 'Cairo’s kitchen, delivered', 'ar' => 'مطابخ القاهرة توصلك'],
            'awfar-vendor' => ['en' => 'Discount packs for the household', 'ar' => 'عروض الجملة للبيت'],
            'ed-furniture-vendor' => ['en' => 'Egyptian design furniture', 'ar' => 'أثاث بتصميم مصري'],
            'shein-egypt-vendor' => ['en' => 'Fast fashion, huge catalogue', 'ar' => 'أزياء سريعة باختيار واسع'],
            'ace-egypt-vendor' => ['en' => 'Hardware, tools and DIY', 'ar' => 'عدد وأدوات ومستلزمات المنزل'],
            'brimore-vendor' => ['en' => 'Direct-selling Egyptian brands', 'ar' => 'علامات مصرية بالبيع المباشر'],
            'zumra-food-vendor' => ['en' => 'Small-batch pantry goods', 'ar' => 'مؤونة بكميات صغيرة'],
        ];

        foreach ($copy as $slug => $pair) {
            \Illuminate\Support\Facades\DB::table('vendors')->where('slug', $slug)->update([
                'description' => $pair['en'],
                'updated_at' => $this->seedNow(),
            ]);
        }
    }

    /**
     * Test-junk rows (duplicate "Chelsea Carey" categories with lorem slugs)
     * must not render on the storefront tree.
     */
    protected function decommissionJunkCategories(): void
    {
        // `categories.slug` is translatable too — target by the translation
        // table, not a base column.
        $ids = \Illuminate\Support\Facades\DB::table('category_translations')
            ->whereIn('slug', ['Totam quisquam dolor', 'Totam quisquam dolorssssssssss'])
            ->pluck('category_id');

        \Illuminate\Support\Facades\DB::table('categories')->whereIn('id', $ids)->update([
            'is_active' => 0,
            'updated_at' => $this->seedNow(),
        ]);
    }
}
