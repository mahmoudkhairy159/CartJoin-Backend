<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('faq_categories', function (Blueprint $table): void {
            $table->unsignedTinyInteger('is_general')->nullable();
            $table->unique(['tenant_id', 'is_general'], 'faq_categories_general_unique');
        });
    }

    public function down(): void
    {
        Schema::table('faq_categories', function (Blueprint $table): void {
            $table->dropUnique('faq_categories_general_unique');
            $table->dropColumn('is_general');
        });
    }
};
