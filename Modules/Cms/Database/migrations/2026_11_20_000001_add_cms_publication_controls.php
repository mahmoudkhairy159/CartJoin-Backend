<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RESOURCES = ['cms_pages', 'content_blocks', 'navigation_menus'];

    public function up(): void
    {
        Schema::create('cms_publication_generations', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('generation')->default(0);
        });

        foreach (self::RESOURCES as $resource) {
            Schema::table($resource, function (Blueprint $table): void {
                $table->timestamp('moderation_held_at')->nullable();
                $table->string('moderation_reason', 500)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::RESOURCES as $resource) {
            Schema::table($resource, function (Blueprint $table): void {
                $table->dropColumn(['moderation_held_at', 'moderation_reason']);
            });
        }

        Schema::dropIfExists('cms_publication_generations');
    }
};
