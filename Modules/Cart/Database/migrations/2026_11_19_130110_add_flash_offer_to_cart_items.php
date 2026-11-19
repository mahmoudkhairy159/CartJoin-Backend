<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cart_items', fn (Blueprint $table) => $table->json('flash_sale_offer')->nullable());
    }

    public function down(): void
    {
        Schema::table('cart_items', fn (Blueprint $table) => $table->dropColumn('flash_sale_offer'));
    }
};
