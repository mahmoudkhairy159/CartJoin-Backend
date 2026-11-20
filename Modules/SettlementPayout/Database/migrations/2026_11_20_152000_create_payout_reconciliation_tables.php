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
        Schema::create('payout_reconciliation_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('account_key', 64);
            $table->text('account_reference');
            $table->string('statement_reference', 128);
            $table->string('content_hash', 64);
            $table->unsignedBigInteger('requested_by_id');
            $table->unsignedSmallInteger('row_count');
            $table->unsignedSmallInteger('replayed_rows')->default(0);
            $table->unsignedInteger('dispatch_version')->default(1);
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'account_key', 'statement_reference'], 'payout_recon_import_identity');
            $table->unique(['tenant_id', 'id'], 'payout_recon_import_owner');
        });

        Schema::create('payout_reconciliation_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('import_id');
            $table->string('account_key', 64);
            $table->string('line_reference', 128);
            $table->string('content_hash', 64);
            $table->string('transfer_reference', 128);
            $table->string('original_transfer_reference', 128)->nullable();
            $table->string('payout_number', 64)->nullable();
            $table->text('destination_reference')->nullable();
            $table->string('currency_code', 3);
            $table->decimal('amount', 12, 2);
            $table->dateTime('occurred_at');
            $table->unsignedTinyInteger('entry_type')->comment('1=transfer, 2=return');
            $table->unsignedTinyInteger('status')->default(1)->comment('1=queued, 2=matched, 3=unmatched, 4=duplicate, 5=returned, 6=mismatch');
            $table->unsignedBigInteger('candidate_payout_id')->nullable();
            $table->json('findings')->nullable();
            $table->string('classification_key', 64)->nullable();
            $table->dateTime('classified_at')->nullable();
            $table->timestamps();
            $table->foreign(['tenant_id', 'import_id'], 'payout_recon_entry_import_owner')
                ->references(['tenant_id', 'id'])->on('payout_reconciliation_imports')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id'], 'payout_recon_entry_owner');
            $table->unique(['tenant_id', 'account_key', 'line_reference', 'content_hash'], 'payout_recon_line_identity');
            $table->index(['tenant_id', 'entry_type', 'transfer_reference'], 'payout_recon_transfer');
            $table->index(['tenant_id', 'payout_number'], 'payout_recon_payout_number');
            $table->index(['tenant_id', 'candidate_payout_id'], 'payout_recon_candidate_payout');
            $table->index(['tenant_id', 'status', 'id'], 'payout_recon_exception_queue');
        });

        Schema::create('payout_reconciliation_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('entry_id');
            $table->string('classification_key', 64);
            $table->unsignedBigInteger('actor_id');
            $table->text('reason');
            $table->dateTime('reviewed_at');
            $table->foreign(['tenant_id', 'entry_id'], 'payout_recon_review_entry_owner')
                ->references(['tenant_id', 'id'])->on('payout_reconciliation_entries')->cascadeOnDelete();
            $table->unique(['tenant_id', 'entry_id', 'classification_key'], 'payout_recon_review_identity');
        });
    }

    public function down(): void
    {
        if (DB::table('payout_reconciliation_imports')->exists()) {
            throw new RuntimeException('Rolling back would remove imported payout reconciliation evidence.');
        }

        Schema::dropIfExists('payout_reconciliation_reviews');
        Schema::dropIfExists('payout_reconciliation_entries');
        Schema::dropIfExists('payout_reconciliation_imports');
    }
};
