<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_vendor_access', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('branch_id');
            $table->foreign('branch_id')->references('id')->on('tenant_branches')->onDelete('cascade');

            // Soft cross-module reference to vendors — no FK
            $table->unsignedBigInteger('vendor_id');

            $table->unsignedTinyInteger('can_stock')->default(0);
            $table->unsignedTinyInteger('can_fulfill')->default(0);

            $table->timestamps();

            $table->unique(['tenant_id', 'branch_id', 'vendor_id']);
            $table->index(['tenant_id', 'vendor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_vendor_access');
    }
};
