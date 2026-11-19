<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('announcement_bar_page_mask')->default(0);
            $table->dateTime('announcement_bar_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->dropColumn(['announcement_bar_page_mask', 'announcement_bar_expires_at']);
        });
    }
};
