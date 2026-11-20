<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-2 item 5: cancel metadata on invoices.
 *
 * `InvoiceService::cancel()` previously only logged the reason; the
 * audit trail now lives on the row itself: why the invoice was cancelled,
 * who (polymorphic actor, null for system-triggered cancels) and when.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->text('cancel_reason')->nullable()->after('paid_at');
            $table->nullableMorphs('cancelled_by', 'invoices_cancelled_by_idx');
            $table->timestamp('cancelled_at')->nullable()->after('cancelled_by_id');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropIndex('invoices_cancelled_by_idx');
            $table->dropColumn(['cancel_reason', 'cancelled_by_type', 'cancelled_by_id', 'cancelled_at']);
        });
    }
};
