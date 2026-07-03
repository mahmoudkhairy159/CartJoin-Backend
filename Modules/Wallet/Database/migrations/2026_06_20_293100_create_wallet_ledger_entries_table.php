<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_ledger_entries', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('wallet_account_id');
            $table->foreign('wallet_account_id')->references('id')->on('wallet_accounts')->onDelete('cascade');

            $table->enum('type', ['credit', 'debit'])->default('credit');
            $table->decimal('amount', 12, 2)->default(0);
            $table->decimal('balance_after', 12, 2)->default(0);

            // Polymorphic source (refund, gift_card, adjustment, etc.)
            $table->nullableMorphs('source');

            $table->string('description')->nullable();

            // Append-only ledger — created_at only
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'wallet_account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_ledger_entries');
    }
};
