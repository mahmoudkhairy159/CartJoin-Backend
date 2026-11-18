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
        if (DB::connection()->getDriverName() === 'mysql') {
            Schema::table('product_translations', fn (Blueprint $table) => $table->fullText(['name', 'slug', 'description'], 'catalog_keywords_ft'));
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            Schema::table('product_translations', fn (Blueprint $table) => $table->dropFullText('catalog_keywords_ft'));
        }
    }
};
