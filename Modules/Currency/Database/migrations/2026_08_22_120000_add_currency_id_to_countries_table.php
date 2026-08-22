<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lives in Currency (not Area) because module_order migrates Area before
 * Currency — a constrained FK from countries → currencies can only be added
 * after the currencies table exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('countries', function (Blueprint $table) {
            $table->foreignId('currency_id')
                ->nullable()
                ->after('latitude')
                ->constrained('currencies')
                ->restrictOnDelete()
                ->index();
        });
    }

    public function down(): void
    {
        Schema::table('countries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('currency_id');
        });
    }
};
