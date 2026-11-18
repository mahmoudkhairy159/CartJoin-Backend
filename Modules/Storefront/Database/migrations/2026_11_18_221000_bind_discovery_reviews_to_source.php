<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discovery_offers', fn (Blueprint $table) => $table->string('approved_source_hash', 64)->nullable());
        Schema::table('discovery_reviews', fn (Blueprint $table) => $table->string('source_hash', 64)->nullable());
    }

    public function down(): void
    {
        Schema::table('discovery_reviews', fn (Blueprint $table) => $table->dropColumn('source_hash'));
        Schema::table('discovery_offers', fn (Blueprint $table) => $table->dropColumn('approved_source_hash'));
    }
};
