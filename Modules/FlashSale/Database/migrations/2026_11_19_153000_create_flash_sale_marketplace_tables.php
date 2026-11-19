<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flash_sale_proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('flash_sale_id')->constrained('flash_sales')->cascadeOnDelete();
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('variant_id');
            $table->decimal('sale_price', 10, 2);
            $table->unsignedInteger('stock_limit');
            $table->unsignedInteger('per_buyer_limit')->nullable();
            $table->decimal('max_markdown_per_unit', 10, 2);
            $table->unsignedTinyInteger('allow_stacking')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('submitted_by');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('approved_enrollment_id')->nullable();
            $table->unsignedBigInteger('replaces_proposal_id')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'flash_sale_id', 'vendor_id', 'status'], 'flash_proposals_lookup');
        });

        Schema::table('flash_sale_products', function (Blueprint $table): void {
            $table->unsignedBigInteger('vendor_proposal_id')->nullable();
            $table->decimal('max_markdown_per_unit', 10, 2)->nullable();
            $table->unsignedTinyInteger('allow_stacking')->nullable();
        });

        Schema::table('flash_sale_allocations', fn (Blueprint $table) => $table->unsignedBigInteger('vendor_proposal_id')->nullable());

        Schema::create('flash_sale_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('flash_sale_id')->constrained('flash_sales')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'flash_sale_id', 'user_id'], 'flash_reminder_customer_unique');
            $table->index(['tenant_id', 'sent_at', 'id'], 'flash_reminder_delivery');
        });

        Schema::create('flash_sale_staff_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('flash_sale_id')->constrained('flash_sales')->cascadeOnDelete();
            $table->unsignedBigInteger('tenant_admin_id');
            $table->unsignedTinyInteger('kind');
            $table->timestamp('sent_at');
            $table->unique(['tenant_id', 'flash_sale_id', 'tenant_admin_id', 'kind'], 'flash_staff_notice_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_sale_staff_notices');
        Schema::dropIfExists('flash_sale_reminders');
        Schema::table('flash_sale_allocations', fn (Blueprint $table) => $table->dropColumn('vendor_proposal_id'));
        Schema::table('flash_sale_products', fn (Blueprint $table) => $table->dropColumn(['vendor_proposal_id', 'max_markdown_per_unit', 'allow_stacking']));
        Schema::dropIfExists('flash_sale_proposals');
    }
};
