<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_requests', function (Blueprint $table): void {
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->index(['tenant_id', 'status', 'expires_at'], 'return_expiry_work');
            $table->unique(['tenant_id', 'id'], 'return_request_tenant_unique');
        });

        Schema::table('return_items', function (Blueprint $table): void {
            $table->unsignedInteger('quantity_to_restock')->nullable();
            $table->unsignedBigInteger('restock_location_id')->nullable();
        });

        Schema::table('return_shipments', function (Blueprint $table): void {
            $table->unique(['return_request_id', 'id'], 'return_shipment_owner_unique');
        });

        Schema::create('return_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('return_request_id');
            $table->unsignedBigInteger('return_shipment_id')->nullable();
            $table->uuid('request_id');
            $table->char('fingerprint', 64);
            $table->json('lines');
            $table->unsignedTinyInteger('finalized')->default(0);
            $table->nullableMorphs('recorded_by');
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'return_request_id'], 'return_receipt_owner_fk')
                ->references(['tenant_id', 'id'])->on('return_requests')->cascadeOnDelete();
            $table->foreign(['return_request_id', 'return_shipment_id'], 'return_receipt_shipment_fk')
                ->references(['return_request_id', 'id'])->on('return_shipments')->cascadeOnDelete();
            $table->unique(['return_request_id', 'request_id'], 'return_receipt_request_unique');
            $table->unique(['return_request_id', 'return_shipment_id'], 'return_receipt_shipment_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_receipts');

        Schema::table('return_shipments', function (Blueprint $table): void {
            $table->dropUnique('return_shipment_owner_unique');
        });

        Schema::table('return_items', function (Blueprint $table): void {
            $table->dropColumn(['quantity_to_restock', 'restock_location_id']);
        });

        Schema::table('return_requests', function (Blueprint $table): void {
            $table->dropUnique('return_request_tenant_unique');
            $table->dropIndex('return_expiry_work');
            $table->dropColumn(['expires_at', 'cancelled_at', 'expired_at']);
        });
    }
};
