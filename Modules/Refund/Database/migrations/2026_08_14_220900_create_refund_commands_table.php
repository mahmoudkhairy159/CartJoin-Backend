<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Refund command/allocation-group identity (BUG-004, DATA-001).
 *
 * One RefundCommand represents one logical refund decision: an optional
 * tenant-scoped idempotency key (so retries return the same legs instead of
 * duplicating them) and an optional typed source (return, direct approval,
 * cancellation, system) so downstream classification stops guessing from
 * free-text reason strings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refund_commands', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('order_id');
            $table->string('idempotency_key', 191)->nullable();
            $table->string('source_type', 32)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->nullableMorphs('initiated_by');
            $table->timestamps();

            $table->foreign('tenant_id', 'rfc_tenant_fk')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('order_id', 'rfc_order_fk')->references('id')->on('orders')->restrictOnDelete();

            // NULL idempotency_key rows never collide (MySQL unique indexes
            // permit multiple NULLs) — only an actually-supplied key is
            // deduplicated per tenant.
            $table->unique(['tenant_id', 'idempotency_key'], 'rfc_tenant_idempotency_uq');
            $table->index(['tenant_id', 'source_type', 'source_id'], 'rfc_tenant_source_idx');
        });

        Schema::table('refunds', function (Blueprint $table): void {
            $table->unsignedBigInteger('refund_command_id')->nullable()->after('order_id');
            $table->foreign('refund_command_id', 'refunds_command_fk')
                ->references('id')->on('refund_commands')
                ->restrictOnDelete();
            $table->index('refund_command_id', 'refunds_command_idx');
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropForeign('refunds_command_fk');
            $table->dropIndex('refunds_command_idx');
            $table->dropColumn('refund_command_id');
        });

        Schema::dropIfExists('refund_commands');
    }
};
