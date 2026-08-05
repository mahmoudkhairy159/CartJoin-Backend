<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive amendment to `settlements` (data-model.md §2).
 *
 * Adds currency linkage, lifecycle/audit/snapshot/hash columns, immutable
 * settlement number, and the period-identity uniqueness that the original
 * scaffold lacked. Money columns retain decimal(12,2). The previous enum
 * status column is converted to a string so the full SettlementStatus value
 * set (generating/closed/approved/payout_pending/paid/disputed/failed) can be
 * stored; no data migration is needed because the scaffold held no data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settlements', function (Blueprint $table) {
            // Drop the scaffold enum status so we can widen it to a string.
            // SQLite (test env) ignores the declared type list; MySQL needs an
            // explicit change to a non-enum column.
            $table->string('status', 32)->default('generating')->change();

            // Tenant-visible immutable identifier (unique per tenant).
            $table->string('settlement_number', 64)->nullable()->after('id');

            $table->foreignId('currency_id')
                ->after('vendor_id')
                ->constrained('currencies')
                ->restrictOnDelete();

            // Signed carry-forward balance (negative/below-minimum periods).
            $table->decimal('carry_forward_amount', 12, 2)->default('0.00')->after('net_amount');

            // Snapshot of the schedule used to generate this statement (history).
            $table->json('settings_snapshot')->nullable()->after('carry_forward_amount');

            // sha256 hash of the canonical ordered line/totals payload.
            $table->char('calculation_hash', 64)->nullable()->after('settings_snapshot');

            // Lifecycle evidence timestamps.
            $table->timestamp('closed_at')->nullable()->after('calculation_hash');
            $table->timestamp('approved_at')->nullable()->after('closed_at');
            $table->timestamp('disputed_at')->nullable()->after('approved_at');
            $table->timestamp('paid_at')->nullable()->after('disputed_at');

            // Approval / dispute / failure evidence.
            $table->text('approval_note')->nullable()->after('approved_at');
            $table->text('dispute_reason')->nullable()->after('disputed_at');
            $table->string('failure_reason')->nullable()->after('paid_at');

            // Actor morphs for finance approval/dispute evidence.
            $table->nullableMorphs('approved_by');
            $table->nullableMorphs('disputed_by');

            // Unique tenant-visible statement number.
            $table->unique(['tenant_id', 'settlement_number']);

            // Period identity — one statement per tenant/vendor/currency/window.
            $table->unique(['tenant_id', 'vendor_id', 'currency_id', 'period_start', 'period_end'], 'settlements_period_unique');

            $table->index(['tenant_id', 'vendor_id', 'currency_id', 'status']);
            $table->index(['tenant_id', 'status', 'period_end']);
        });
    }

    public function down(): void
    {
        Schema::table('settlements', function (Blueprint $table) {
            $table->dropMorphs('approved_by');
            $table->dropMorphs('disputed_by');

            $table->dropIndex(['tenant_id', 'status', 'period_end']);
            $table->dropIndex(['tenant_id', 'vendor_id', 'currency_id', 'status']);
            $table->dropUnique('settlements_period_unique');
            $table->dropUnique(['tenant_id', 'settlement_number']);

            $table->dropColumn([
                'settlement_number',
                'currency_id',
                'carry_forward_amount',
                'settings_snapshot',
                'calculation_hash',
                'closed_at',
                'approved_at',
                'disputed_at',
                'paid_at',
                'approval_note',
                'dispute_reason',
                'failure_reason',
            ]);

            // Restore the scaffold enum.
            $table->enum('status', ['open', 'closed', 'paid', 'disputed'])->default('open')->change();
        });
    }
};
