<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_vendors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('vendor_id');
            // Status: 1=pending, 2=approved, 3=suspended, 4=rejected
            // @see \Modules\Vendor\App\Enums\TenantVendorStatus
            $table->unsignedTinyInteger('status')->default(1);
            $table->decimal('commission_percentage', 5, 2)->default(0);
            $table->unsignedBigInteger('approved_by_id')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'vendor_id']);
            $table->index(['tenant_id', 'status']);
            $table->index(['vendor_id', 'status']);

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('vendor_id')->references('id')->on('vendors')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_vendors');
    }
};
