<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_transactions', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('loyalty_account_id');
            $table->foreign('loyalty_account_id')->references('id')->on('loyalty_accounts')->onDelete('cascade');

            // LoyaltyTransactionType: positive integer-backed enum (1..15).
            $table->tinyInteger('type')->unsigned()->default(1);

            $table->integer('points');
            $table->bigInteger('balance_after')->default(0);

            // Polymorphic reference (order, refund, review, etc.)
            $table->nullableMorphs('reference');

            $table->timestamp('expires_at')->nullable();
            $table->string('notes')->nullable();

            $table->timestamps();

            $table->index(['tenant_id', 'loyalty_account_id']);
            $table->index(['tenant_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_transactions');
    }
};
