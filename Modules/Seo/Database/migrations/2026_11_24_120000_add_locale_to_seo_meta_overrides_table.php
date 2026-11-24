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
        Schema::table('seo_meta_overrides', function (Blueprint $table): void {
            $table->string('locale', 3)->default('all');
            $table->unsignedTinyInteger('noindex')->nullable()->default(null)->change();
            $table->unique(['tenant_id', 'entity_type', 'entity_id', 'locale'], 'seo_meta_tenant_entity_locale_unique');
        });
        Schema::table('seo_meta_overrides', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        DB::table('seo_meta_overrides')->where('locale', '!=', 'all')->delete();
        DB::table('seo_meta_overrides')->whereNull('noindex')->update(['noindex' => 0]);
        Schema::table('seo_meta_overrides', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'entity_type', 'entity_id']);
            $table->dropUnique('seo_meta_tenant_entity_locale_unique');
        });
        Schema::table('seo_meta_overrides', function (Blueprint $table): void {
            $table->dropColumn('locale');
            $table->unsignedTinyInteger('noindex')->default(0)->change();
        });
    }
};
