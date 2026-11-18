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
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->string('subject');
            $table->text('description')->nullable();
            $table->string('image')->nullable();

            // Polymorphic creator (User / Admin / TenantAdmin / VendorAdmin)
            $table->nullableMorphs('creator');

            // Polymorphic assignee (TenantAdmin / Admin / VendorAdmin)
            $table->nullableMorphs('assigned');

            $table->tinyInteger('status')->default(1); // 1=submitted, 2=reviewing, 3=resolved, 4=rejected
            $table->tinyInteger('priority')->default(2); // 1=low, 2=normal, 3=high, 4=urgent

            $table->text('response')->nullable();

            $table->unsignedBigInteger('reviewed_by')->nullable();

            $table->timestamp('reviewed_at')->nullable();

            $table->timestamps();

            // Indexes
            $table->index(['tenant_id', 'status']);
            $table->index('priority');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('support_tickets');
    }
};
