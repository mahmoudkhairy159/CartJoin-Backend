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
        Schema::create('storefront_design_publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('revision');
            $table->unsignedTinyInteger('scope')->comment('1=baseline, 2=design, 3=home');
            $table->foreignId('actor_id')->nullable()->constrained('tenant_admins')->nullOnDelete();
            $table->json('snapshot');
            $table->timestamp('published_at');
            $table->unique(['tenant_id', 'revision']);
        });

        DB::table('tenants')
            ->leftJoin('storefront_designs as design', 'design.tenant_id', '=', 'tenants.id')
            ->leftJoin('storefront_settings as settings', 'settings.tenant_id', '=', 'tenants.id')
            ->where(fn ($rows) => $rows->whereNotNull('design.tenant_id')->orWhereNotNull('settings.tenant_id'))
            ->select('tenants.id as tenant_id', 'design.revision', 'design.published', 'settings.logo', 'settings.favicon',
                'settings.announcement_bar_text', 'settings.home_config', 'settings.footer_copyright_text', 'settings.social_links')
            ->chunkById(200, function (Collection $rows): void {
                $now = now();
                DB::table('storefront_design_publications')->insert($rows->map(fn ($row): array => [
                    'tenant_id' => $row->tenant_id,
                    'revision' => $row->revision ?? 0,
                    'scope' => 1,
                    'snapshot' => json_encode([
                        'design' => $row->published !== null ? json_decode($row->published, true, flags: JSON_THROW_ON_ERROR) : [],
                        'legacy' => [
                            'logo' => $row->logo,
                            'favicon' => $row->favicon,
                            'announcement_bar_text' => $row->announcement_bar_text,
                            'footer_copyright_text' => $row->footer_copyright_text,
                            'social_links' => $row->social_links !== null ? json_decode($row->social_links, true, flags: JSON_THROW_ON_ERROR) : null,
                            'home_config' => $row->home_config !== null ? json_decode($row->home_config, true, flags: JSON_THROW_ON_ERROR) : null,
                        ],
                    ], JSON_THROW_ON_ERROR),
                    'published_at' => $now,
                ])->all());
            }, 'tenants.id', 'tenant_id');
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_design_publications');
    }
};
