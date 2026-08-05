<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Turns order_item_commissions into a self-explaining audit snapshot
 * (data-model.md Migration 2).
 *
 * Backs capture idempotency with a database UNIQUE constraint
 * (REQ-057-010) rather than only an application check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_item_commissions', function (Blueprint $table): void {
            $table->decimal('commission_base_amount', 12, 2)->default('0.00')->after('gross_amount');
            $table->unsignedTinyInteger('commission_type')->default(1)->after('commission_amount');
            $table->decimal('commission_value', 10, 2)->default('0.00')->after('commission_type');
            $table->unsignedBigInteger('commission_rule_id')->nullable()->after('commission_value');

            $table->string('resolution_source', 30)->default('config_default')->after('commission_rule_id');
            $table->json('resolution_trace')->nullable()->after('resolution_source');
            $table->json('base_components')->nullable()->after('resolution_trace');

            $table->unsignedBigInteger('currency_id')->after('base_components');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');

            $table->unsignedTinyInteger('status')->default(1)->after('currency_id');
            $table->timestamp('settled_at')->nullable()->after('status');

            // A fixed rule has no percentage — make nullable.
            $table->decimal('commission_percentage', 5, 2)->nullable()->change();

            // Capture idempotency, enforced by the database.
            // The row is write-once, so partial duplicates must be impossible.
            $table->unique(['tenant_id', 'order_item_id']);

            $table->index(['tenant_id', 'vendor_id', 'status']);
            $table->index(['tenant_id', 'currency_id', 'created_at']);
            $table->index(['commission_rule_id']);
        });
    }

    public function down(): void
    {
        Schema::table('order_item_commissions', function (Blueprint $table): void {
            $table->dropIndex(['commission_rule_id']);
            $table->dropIndex(['tenant_id', 'currency_id', 'created_at']);
            $table->dropIndex(['tenant_id', 'vendor_id', 'status']);
            $table->dropUnique(['tenant_id', 'order_item_id']);

            $table->dropColumn('settled_at');
            $table->dropColumn('status');

            $table->dropForeign(['currency_id']);
            $table->dropColumn('currency_id');

            $table->dropColumn('base_components');
            $table->dropColumn('resolution_trace');
            $table->dropColumn('resolution_source');
            $table->dropColumn('commission_rule_id');
            $table->dropColumn('commission_value');
            $table->dropColumn('commission_type');
            $table->dropColumn('commission_base_amount');

            $table->decimal('commission_percentage', 5, 2)->default('0.00')->nullable(false)->change();
        });
    }
};
