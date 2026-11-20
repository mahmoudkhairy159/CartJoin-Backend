<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_card_reservation_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('idempotency_key');
            $table->char('fingerprint', 64);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['tenant_id', 'idempotency_key'], 'gc_reservation_operation_key');
        });

        Schema::table('gift_card_reservations', function (Blueprint $table): void {
            $table->foreignId('reservation_operation_id')->nullable()
                ->constrained('gift_card_reservation_operations', indexName: 'gc_reservations_operation_fk')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('gift_card_reservations', function (Blueprint $table): void {
            $table->dropForeign('gc_reservations_operation_fk');
            $table->dropColumn('reservation_operation_id');
        });
        Schema::dropIfExists('gift_card_reservation_operations');
    }
};
