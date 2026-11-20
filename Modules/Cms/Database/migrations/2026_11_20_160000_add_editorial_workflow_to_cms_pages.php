<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Support\CmsPageSlug;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cms_pages', function (Blueprint $table): void {
            $table->unsignedBigInteger('revision')->default(0);
            $table->unsignedBigInteger('draft_revision_id')->nullable();
            $table->unsignedBigInteger('published_revision')->nullable();
            $table->timestamp('live_updated_at')->nullable();
            $table->unsignedBigInteger('scheduled_revision')->nullable();
            $table->json('scheduled_blocks')->nullable();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->string('schedule_error')->nullable();
            $table->foreignId('scheduled_by_id')->nullable()->constrained('tenant_admins')->nullOnDelete();
            $table->json('blocks')->nullable();
            $table->json('published_media')->nullable();
            $table->unsignedBigInteger('published_social_image_id')->nullable();
        });

        Schema::table('cms_page_media', function (Blueprint $table): void {
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->json('variants')->nullable();
        });

        Schema::create('cms_page_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cms_page_id')->constrained('cms_pages')->cascadeOnDelete();
            $table->unsignedBigInteger('revision');
            $table->json('snapshot');
            $table->nullableMorphs('created_by', 'cms_page_revisions_actor_index');
            $table->timestamps();
            $table->unique(['cms_page_id', 'revision']);
        });

        Schema::create('cms_page_aliases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('cms_page_id')->constrained('cms_pages')->cascadeOnDelete();
            $table->char('path_key', 64);
            $table->string('slug');
            $table->string('locale', 10)->nullable();
            $table->unsignedTinyInteger('is_draft')->default(0);
            $table->unsignedTinyInteger('is_live')->default(0);
            $table->unsignedTinyInteger('is_historical')->default(0);
            $table->unique(['tenant_id', 'path_key']);
        });

        $collisions = 0;
        $reserve = function (object $page, string $slug, ?string $locale) use (&$collisions): void {
            $key = CmsPageSlug::key($slug);
            if (! CmsPageSlug::valid($slug)) {
                $collisions++;

                return;
            }

            $inserted = DB::table('cms_page_aliases')->insertOrIgnore([
                'tenant_id' => $page->tenant_id,
                'cms_page_id' => $page->id,
                'path_key' => $key,
                'slug' => $slug,
                'locale' => $locale,
                'is_draft' => 1,
                'is_live' => (int) $page->status === CmsPageStatus::PUBLISHED->value ? 1 : 0,
            ]);

            if (! $inserted && DB::table('cms_page_aliases')
                ->where('tenant_id', $page->tenant_id)->where('path_key', $key)
                ->where('cms_page_id', '!=', $page->id)->exists()) {
                $collisions++;
            }
        };

        // Reserve actual canonical URLs first, then resolve pre-existing alias
        // collisions deterministically by the oldest page and translation id.
        DB::table('cms_pages')->select(['id', 'tenant_id', 'slug', 'status'])->chunkById(500,
            fn ($pages) => $pages->each(fn ($page) => $reserve($page, $page->slug, null)));

        DB::table('cms_page_translations as translation')
            ->join('cms_pages as page', 'page.id', '=', 'translation.cms_page_id')
            ->select(['translation.id as translation_id', 'translation.slug', 'translation.locale', 'page.id', 'page.tenant_id', 'page.status'])
            ->chunkById(500, fn ($pages) => $pages->each(fn ($page) => $reserve($page, $page->slug, $page->locale)),
                'translation.id', 'translation_id');

        if ($collisions > 0) {
            Log::warning('CMS page aliases skipped during normalization backfill.', ['invalid_or_conflicting' => $collisions]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_page_aliases');
        Schema::dropIfExists('cms_page_revisions');
        Schema::table('cms_page_media', function (Blueprint $table): void {
            $table->dropColumn(['width', 'height', 'variants']);
        });
        Schema::table('cms_pages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('scheduled_by_id');
            $table->dropIndex(['scheduled_at']);
            $table->dropColumn(['revision', 'draft_revision_id', 'published_revision', 'live_updated_at', 'scheduled_revision', 'scheduled_blocks', 'scheduled_at', 'schedule_error', 'blocks', 'published_media', 'published_social_image_id']);
        });
    }
};
