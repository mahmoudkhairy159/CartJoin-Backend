<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('state_id')->constrained('states')->onDelete('cascade');
            $table->foreignId('country_id')->constrained('countries')->onDelete('cascade');
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->foreignId('updated_by')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->tinyInteger('is_active')->default(1);
            $table->timestamps();
            $table->index('is_active');
            $table->index('country_id');
            $table->index('state_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * REQ-023-001: the previous down() targeted 'countries' to drop FKs/indexes
     * that actually belong to 'cities', which threw on rollback. Dropping the
     * table implicitly removes its foreign keys and indexes, so a single
     * dropIfExists('cities') correctly reverses the up() without touching
     * 'countries' — matching Constitution Principle V (every migration MUST
     * have a matching down() that reverses it).
     */
    public function down(): void
    {
        Schema::dropIfExists('cities');
    }
};
