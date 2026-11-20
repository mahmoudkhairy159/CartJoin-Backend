<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-locale labels for navigation menu items.
 *
 * The storefront seeder used to store the Arabic text in the single `label`
 * column, so English shoppers saw Arabic footer links. This adds the
 * translations table and gives the seeded items both labels. Both steps are
 * idempotent: the later CMS editorial migration creates the same table.
 */
return new class extends Migration
{
    /** Seeded items, matched by menu location, URL and the exact legacy label. */
    private const LEGACY_LABELS = [
        'footer' => [
            '/shop' => ['en' => 'All products', 'ar' => 'كل المنتجات'],
            '/brands' => ['en' => 'Brands', 'ar' => 'الماركات'],
            '/vendor' => ['en' => 'Vendors', 'ar' => 'البائعون'],
            '/flash' => ['en' => 'Flash sale', 'ar' => 'عرض خاطف'],
            '/journal' => ['en' => 'Journal', 'ar' => 'الجورنال'],
        ],
        'header' => [
            '/' => ['en' => 'Home', 'ar' => 'الرئيسية'],
            '/pages/about-us' => ['en' => 'About', 'ar' => 'من نحن'],
            '/pages/privacy-policy' => ['en' => 'Privacy', 'ar' => 'الخصوصية'],
            '/pages/terms-of-service' => ['en' => 'Terms', 'ar' => 'الشروط'],
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('navigation_menu_item_translations')) {
            Schema::create('navigation_menu_item_translations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('navigation_menu_item_id');
                $table->string('locale', 10);
                $table->string('label');
            });
        }

        // MySQL may have created the table before rejecting the original foreign key name.
        if (! Schema::hasIndex('navigation_menu_item_translations', 'navigation_item_locale_unique', 'unique')) {
            Schema::table('navigation_menu_item_translations', function (Blueprint $table): void {
                $table->unique(['navigation_menu_item_id', 'locale'], 'navigation_item_locale_unique');
            });
        }
        $foreignKeys = Schema::getForeignKeys('navigation_menu_item_translations');
        if (! in_array(['navigation_menu_item_id'], array_column($foreignKeys, 'columns'), true)) {
            Schema::table('navigation_menu_item_translations', function (Blueprint $table): void {
                $table->foreign('navigation_menu_item_id', 'nmi_translations_item_fk')
                    ->references('id')->on('navigation_menu_items')->cascadeOnDelete();
            });
        }

        $urls = array_merge(...array_map('array_keys', array_values(self::LEGACY_LABELS)));

        DB::table('navigation_menu_items')
            ->join('navigation_menus', 'navigation_menus.id', '=', 'navigation_menu_items.navigation_menu_id')
            ->whereIn('navigation_menus.location', array_keys(self::LEGACY_LABELS))
            ->whereIn('navigation_menu_items.url', $urls)
            ->select('navigation_menu_items.id', 'navigation_menu_items.url', 'navigation_menu_items.label', 'navigation_menus.location')
            ->chunkById(250, function ($items): void {
                $rows = [];
                foreach ($items as $item) {
                    $labels = self::LEGACY_LABELS[$item->location][$item->url] ?? null;
                    if ($labels === null) {
                        continue;
                    }
                    $legacy = $item->location === 'header' ? $labels['en'].' / '.$labels['ar'] : $labels['ar'];
                    // A label the tenant has since edited is theirs; leave it alone.
                    if ($item->label !== $legacy) {
                        continue;
                    }
                    foreach ($labels as $locale => $label) {
                        $rows[] = ['navigation_menu_item_id' => $item->id, 'locale' => $locale, 'label' => $label];
                    }
                }
                if ($rows !== []) {
                    DB::table('navigation_menu_item_translations')->insertOrIgnore($rows);
                }
            }, 'navigation_menu_items.id', 'id');
    }

    public function down(): void
    {
        // Both migrations may run in separate batches on an existing database.
        if (! Schema::hasTable('navigation_menu_revisions')) {
            Schema::dropIfExists('navigation_menu_item_translations');
        }
    }
};
