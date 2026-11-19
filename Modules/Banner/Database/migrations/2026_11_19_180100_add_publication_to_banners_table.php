<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table): void {
            $table->unsignedTinyInteger('is_published')->default(1);
            $table->json('published_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        // Legacy readers use the editable columns directly. Preserve the last
        // published content and keep unpublished-only records inactive on rollback.
        DB::transaction(function (): void {
            DB::table('banners')->where('is_published', 0)->update(['is_active' => 0]);
            DB::table('banners')->whereNotNull('published_snapshot')->select('id', 'published_snapshot')
                ->chunkById(100, function (Collection $banners): void {
                    foreach ($banners as $banner) {
                        $snapshot = json_decode($banner->published_snapshot, true, flags: JSON_THROW_ON_ERROR);
                        $translations = $snapshot['translations'];
                        unset($snapshot['translations']);
                        DB::table('banners')->where('id', $banner->id)->update($snapshot);
                        DB::table('banner_translations')->where('banner_id', $banner->id)
                            ->whereNotIn('locale', array_keys($translations))->delete();
                        $rows = [];
                        foreach ($translations as $locale => $fields) {
                            $rows[] = ['banner_id' => $banner->id, 'locale' => $locale] + $fields;
                        }
                        DB::table('banner_translations')->upsert($rows, ['banner_id', 'locale'], ['title', 'slug', 'subtitle', 'description']);
                    }
                });
        });

        Schema::table('banners', function (Blueprint $table): void {
            $table->dropColumn(['is_published', 'published_snapshot']);
        });
    }
};
