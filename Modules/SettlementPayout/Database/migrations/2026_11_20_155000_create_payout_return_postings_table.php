<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payout_return_postings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('entry_id');
            $table->foreignId('payout_id')->constrained('payouts')->restrictOnDelete();
            $table->unsignedBigInteger('vendor_id');
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('transfer_reference', 128);
            $table->decimal('amount', 12, 2);
            $table->dateTime('effective_at');
            $table->dateTime('recorded_at');
            $table->unsignedBigInteger('reviewed_by_id');
            $table->text('reason');
            $table->foreign(['tenant_id', 'entry_id'], 'payout_return_entry_owner')->references(['tenant_id', 'id'])
                ->on('payout_reconciliation_entries')->restrictOnDelete();
            $table->unique(['tenant_id', 'entry_id'], 'payout_return_entry_unique');
            $table->unique(['tenant_id', 'transfer_reference'], 'payout_return_transfer_unique');
            $table->index(['tenant_id', 'vendor_id', 'currency_id', 'recorded_at'], 'payout_return_seller_ledger');
        });
    }

    public function down(): void
    {
        if (DB::table('payout_return_postings')->exists()) {
            throw new RuntimeException('The payout return ledger contains retained financial entries.');
        }
        Schema::dropIfExists('payout_return_postings');
    }
};
