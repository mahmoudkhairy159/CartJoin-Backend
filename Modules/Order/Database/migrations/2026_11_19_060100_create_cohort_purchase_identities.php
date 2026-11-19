<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cohort_order_identities', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('order_id')->unique();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->tinyInteger('is_guest');
            $t->tinyInteger('is_test')->default(0);
            $t->timestamp('recorded_at');
        });
        Schema::create('cohort_order_invoice_links', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('order_id')->unique();
            $t->unsignedBigInteger('invoice_id');
            $t->timestamp('recorded_at');
        });
        Schema::create('cohort_order_item_owners', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('order_id');
            $t->unsignedBigInteger('order_item_id')->unique();
            $t->unsignedBigInteger('vendor_id')->nullable();
            $t->timestamp('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cohort_order_item_owners');
        Schema::dropIfExists('cohort_order_invoice_links');
        Schema::dropIfExists('cohort_order_identities');
    }
};
