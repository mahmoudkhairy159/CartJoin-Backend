<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_locations', function (Blueprint $table): void {
            $table->dropForeign(['tenant_branch_id']);
        });
        Schema::table('inventory_locations', function (Blueprint $table): void {
            $table->foreign('tenant_branch_id')->references('id')->on('tenant_branches')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_locations', function (Blueprint $table): void {
            $table->dropForeign(['tenant_branch_id']);
        });
        Schema::table('inventory_locations', function (Blueprint $table): void {
            $table->foreign('tenant_branch_id')->references('id')->on('tenant_branches')->nullOnDelete();
        });
    }
};
