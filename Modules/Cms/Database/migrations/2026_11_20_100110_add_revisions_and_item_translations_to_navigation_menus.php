<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('navigation_menus', function (Blueprint $table): void {
            $table->unsignedBigInteger('revision')->default(0);
            $table->unsignedBigInteger('published_revision_id')->nullable();
        });

        // Already created (and backfilled) by 2026_11_20_100105 on databases that ran that hotfix.
        if (! Schema::hasTable('navigation_menu_item_translations')) {
            Schema::create('navigation_menu_item_translations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('navigation_menu_item_id')->constrained('navigation_menu_items', 'id', 'nmi_translations_item_fk')->cascadeOnDelete();
                $table->string('locale', 10);
                $table->string('label');
                $table->unique(['navigation_menu_item_id', 'locale'], 'navigation_item_locale_unique');
            });
        }

        Schema::create('navigation_menu_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('navigation_menu_id')->constrained('navigation_menus')->cascadeOnDelete();
            $table->unsignedBigInteger('revision');
            $table->json('payload');
            $table->timestamps();
            $table->unique(['navigation_menu_id', 'revision'], 'navigation_menu_revision_unique');
        });

        $legacyLabels = [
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
        DB::table('navigation_menu_items')
            ->join('navigation_menus', 'navigation_menus.id', '=', 'navigation_menu_items.navigation_menu_id')
            ->whereIn('navigation_menus.location', array_keys($legacyLabels))
            ->whereIn('navigation_menu_items.url', array_merge(array_keys($legacyLabels['header']), array_keys($legacyLabels['footer'])))
            ->select('navigation_menu_items.id', 'navigation_menu_items.url', 'navigation_menu_items.label', 'navigation_menus.location')
            ->chunkById(250, function ($items) use ($legacyLabels): void {
                foreach ($items as $item) {
                    $labels = $legacyLabels[$item->location][$item->url] ?? null;
                    if ($labels === null) {
                        continue;
                    }
                    $legacy = $item->location === 'header' ? $labels['en'].' / '.$labels['ar'] : $labels['ar'];
                    if ($item->label !== $legacy) {
                        continue;
                    }
                    foreach ($labels as $locale => $label) {
                        DB::table('navigation_menu_item_translations')->insertOrIgnore([
                            'navigation_menu_item_id' => $item->id,
                            'locale' => $locale,
                            'label' => $label,
                        ]);
                    }
                }
            }, 'navigation_menu_items.id', 'id');
    }

    public function down(): void
    {
        Schema::dropIfExists('navigation_menu_revisions');
        $labelMigration = '2026_11_20_100105_create_navigation_menu_item_translations_table';
        $migrations = (string) config('database.migrations.table', 'migrations');
        if (! DB::table($migrations)->where('migration', $labelMigration)->exists()) {
            Schema::dropIfExists('navigation_menu_item_translations');
        }
        Schema::table('navigation_menus', function (Blueprint $table): void {
            $table->dropColumn(['revision', 'published_revision_id']);
        });
    }
};
