<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * status is a positive tinyInteger (1=active, 2=frozen, 3=closing, 4=closed).
 * user_id FK is restrict (not cascade) so offboarding cannot erase financial
 * history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_accounts', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->uuid('public_id')->nullable();

            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('restrict');

            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');

            $table->decimal('balance', 10, 2)->default('0.00');
            $table->decimal('held_balance', 10, 2)->default('0.00');
            $table->unsignedTinyInteger('status')->default(1);
            $table->string('status_reason_code', 64)->nullable();
            $table->text('status_note')->nullable();
            $table->nullableMorphs('status_changed_by', 'wa_status_changed_by_idx');
            $table->timestamp('frozen_at')->nullable();
            $table->timestamp('closing_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->unsignedInteger('lock_version')->default(0);

            $table->timestamps();

            $table->unique(
                ['tenant_id', 'user_id', 'currency_id'],
                'wallet_accounts_tenant_user_currency_unique'
            );
            $table->unique('public_id', 'wallet_accounts_public_id_unique');
            $table->index(['tenant_id', 'last_activity_at'], 'wallet_accounts_tenant_activity_idx');
            $table->index(['tenant_id', 'status', 'last_activity_at'], 'wallet_accounts_tenant_status_activity_idx');
            $table->index(['tenant_id', 'currency_id', 'status', 'last_activity_at'], 'wallet_accounts_currency_status_activity_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_accounts');
    }
};
