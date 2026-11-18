<?php

declare(strict_types=1);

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
            // Most recent transition actor (overwritten by every transition).
            $table->unsignedBigInteger('approved_by_id')->nullable();
            // Actor type: 1=platform_admin, 2=tenant_admin, 3=system
            // @see \Modules\Vendor\App\Enums\TenantVendorActorType
            $table->unsignedTinyInteger('approved_by_type')->nullable();
            $table->timestamp('approved_at')->nullable();
            // Immutable original-approval provenance (DATA-003): set once, on
            // the first pending->approved transition, and never overwritten
            // by a later suspend/reactivate/reject.
            $table->unsignedBigInteger('first_approved_by_id')->nullable();
            $table->unsignedTinyInteger('first_approved_by_type')->nullable();
            $table->timestamp('first_approved_at')->nullable();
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
