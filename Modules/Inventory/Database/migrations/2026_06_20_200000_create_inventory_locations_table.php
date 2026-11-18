<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_locations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50);
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedTinyInteger('type')->default(1);
            $table->unsignedBigInteger('tenant_branch_id')->nullable();
            $table->unsignedTinyInteger('is_active')->default(1);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('tenant_branch_id')->references('id')->on('tenant_branches')->nullOnDelete();

            // Per-tenant uniqueness (constitution: uniques are per-tenant, not global).
            $table->unique(['tenant_id', 'code']);
            $table->index('tenant_id');
            $table->index(['tenant_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_locations');
    }
};
