<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only wallet ledger. entry_type is a positive tinyInteger semantic
 * enum (credit/debit meaning is derived from the type, e.g. 11=migration
 * credit, 12=migration debit). wallet_account_id and currency_id FKs are
 * restrict (not cascade) so account/currency removal cannot erase financial
 * history. An entry carries at most one compensation (reversal_of_entry_id
 * is unique).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->nullable();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('wallet_account_id');
            $table->foreign('wallet_account_id')->references('id')->on('wallet_accounts')->onDelete('restrict');

            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');

            $table->unsignedTinyInteger('entry_type');
            $table->decimal('amount', 10, 2)->default('0.00');
            $table->decimal('balance_before', 10, 2);
            $table->decimal('balance_after', 10, 2)->default('0.00');

            $table->string('idempotency_key', 191);
            $table->string('source_event_key', 191);
            $table->char('payload_hash', 64);
            $table->string('source_line_key', 191)->nullable();
            $table->unsignedBigInteger('reversal_of_entry_id')->nullable();
            $table->foreign('reversal_of_entry_id')->references('id')->on('wallet_ledger_entries')->onDelete('restrict');

            $table->nullableMorphs('actor');
            $table->string('reason_code', 64)->nullable();
            $table->string('description', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->string('correlation_id', 191)->nullable();
            $table->timestamp('effective_at')->nullable();

            // Polymorphic source (refund, gift_card, adjustment, etc.)
            $table->nullableMorphs('source');

            // Append-only ledger — created_at only
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'wallet_account_id']);
            $table->unique(['tenant_id', 'idempotency_key'], 'wallet_ledger_tenant_idempotency_unique');
            $table->unique(['tenant_id', 'source_event_key'], 'wallet_ledger_tenant_source_unique');
            $table->unique('public_id', 'wallet_ledger_public_id_unique');

            // An entry carries at most ONE compensation (data model §2). NULLs are
            // not compared by a UNIQUE index, so un-reversed entries are unaffected
            // while a second compensation for the same original is rejected by the
            // database even if the service guard is bypassed.
            $table->unique('reversal_of_entry_id', 'wallet_ledger_reversal_of_unique');

            $table->index(['tenant_id', 'wallet_account_id', 'created_at'], 'wallet_ledger_tenant_account_created_index');
            $table->index(['tenant_id', 'entry_type', 'created_at'], 'wallet_ledger_tenant_type_created_index');
            $table->index(['tenant_id', 'source_type', 'source_id'], 'wallet_ledger_tenant_source_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_ledger_entries');
    }
};
