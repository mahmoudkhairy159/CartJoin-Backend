<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only audit trail of every tenant_vendors status transition
        // (DATA-003). One row per committed transition — never updated, only
        // inserted — so provenance survives later transitions overwriting
        // tenant_vendors' own mutable approved_by_id/approved_at columns.
        Schema::create('tenant_vendor_transitions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_vendor_id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('vendor_id');
            // Status: 1=pending, 2=approved, 3=suspended, 4=rejected
            // @see \Modules\Vendor\App\Enums\TenantVendorStatus
            $table->unsignedTinyInteger('from_status')->nullable();
            $table->unsignedTinyInteger('to_status');
            // Actor type: 1=platform_admin, 2=tenant_admin, 3=system
            // @see \Modules\Vendor\App\Enums\TenantVendorActorType
            $table->unsignedTinyInteger('actor_type');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_vendor_id', 'created_at']);
            $table->index(['tenant_id', 'vendor_id']);

            $table->foreign('tenant_vendor_id')->references('id')->on('tenant_vendors')->onDelete('cascade');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('vendor_id')->references('id')->on('vendors')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_vendor_transitions');
    }
};
