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
        Schema::table('content_blocks', function (Blueprint $table): void {
            $table->unsignedBigInteger('revision')->default(0);
            $table->unsignedBigInteger('published_revision_id')->nullable();
            $table->string('image_url', 2048)->nullable();
            $table->string('link_url', 2048)->nullable();
            $table->json('product_ids')->nullable();
        });

        Schema::table('content_block_translations', function (Blueprint $table): void {
            $table->string('title')->nullable();
            $table->longText('body')->nullable();
            $table->string('image_alt')->nullable();
            $table->string('cta_label')->nullable();
        });

        Schema::create('content_block_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('content_block_id')->constrained('content_blocks')->cascadeOnDelete();
            $table->unsignedBigInteger('revision');
            $table->json('payload');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['content_block_id', 'revision'], 'content_block_revision_unique');
        });

        Schema::create('content_block_placements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('content_block_id')->constrained('content_blocks')->cascadeOnDelete();
            $table->string('location', 32);
            $table->unsignedInteger('sort_order');
            $table->unique(['tenant_id', 'location', 'content_block_id'], 'content_block_placement_unique');
            $table->index(['tenant_id', 'location', 'sort_order'], 'content_block_placement_order');
        });

        DB::table('content_blocks')->select('id', 'tenant_id', 'key')
            ->whereIn('key', ['journal-glazing', 'journal-siwa', 'journal-tanning'])
            ->chunkById(250, function ($blocks): void {
                foreach ($blocks as $block) {
                    DB::table('content_block_placements')->insert([
                        'tenant_id' => $block->tenant_id,
                        'content_block_id' => $block->id,
                        'location' => 'journal',
                        'sort_order' => array_search($block->key, ['journal-glazing', 'journal-siwa', 'journal-tanning'], true),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_block_placements');
        Schema::dropIfExists('content_block_revisions');

        Schema::table('content_block_translations', function (Blueprint $table): void {
            $table->dropColumn(['title', 'body', 'image_alt', 'cta_label']);
        });
        Schema::table('content_blocks', function (Blueprint $table): void {
            $table->dropColumn(['revision', 'published_revision_id', 'image_url', 'link_url', 'product_ids']);
        });
    }
};
