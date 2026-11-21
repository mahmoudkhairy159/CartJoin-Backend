<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('review_images', 'image_variants')) {
            return;
        }

        Schema::table('review_images', function (Blueprint $table) {
            $table->json('image_variants')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('review_images', function (Blueprint $table) {
            $table->dropColumn('image_variants');
        });
    }
};
