<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-locale free-text for branch addresses.
 *
 * Only `address` is language-dependent. `phone`, `postal_code`, coordinates and
 * geo foreign keys stay on `branch_addresses`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_address_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_address_id')->constrained('branch_addresses')->cascadeOnDelete();
            $table->string('locale')->index();
            $table->string('address', 5000)->nullable();
            $table->unique(['branch_address_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_address_translations');
    }
};
