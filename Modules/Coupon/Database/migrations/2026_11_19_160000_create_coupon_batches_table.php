<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupon_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('quantity');
            $table->uuid('request_id');
            $table->char('request_hash', 64);
            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');
            $table->timestamps();

            $table->unique(['tenant_id', 'request_id']);
            $table->index(['tenant_id', 'id']);
        });

        Schema::table('coupons', function (Blueprint $table): void {
            $table->foreignId('coupon_batch_id')->nullable()->constrained('coupon_batches')->nullOnDelete();
            $table->index(['coupon_batch_id', 'tenant_id']);
        });
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $table): void {
            $table->dropForeign(['coupon_batch_id']);
            $table->dropIndex(['coupon_batch_id', 'tenant_id']);
            $table->dropColumn('coupon_batch_id');
        });

        Schema::dropIfExists('coupon_batches');
    }
};
