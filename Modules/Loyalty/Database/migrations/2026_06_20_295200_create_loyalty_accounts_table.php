<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * status is a positive tinyInteger using LoyaltyAccountStatus (1=active...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->nullable();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');

            $table->unsignedBigInteger('loyalty_program_id');
            $table->tinyInteger('status')->unsigned()->default(1); // AccountStatus

            $table->unsignedBigInteger('tier_id')->nullable();
            $table->foreign('tier_id')->references('id')->on('loyalty_tiers')->onDelete('set null');

            $table->timestamp('tier_qualified_at')->nullable();
            $table->timestamp('tier_expires_at')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamp('last_activity_at')->nullable();

            $table->bigInteger('points_balance')->default(0);
            $table->bigInteger('reserved_points')->default(0);
            $table->bigInteger('lifetime_points_earned')->default(0);
            $table->bigInteger('qualifying_points')->default(0);
            $table->bigInteger('qualifying_spend_minor')->default(0);

            $table->timestamps();

            $table->foreign('loyalty_program_id')
                ->references('id')
                ->on('loyalty_programs')
                ->restrictOnDelete();

            $table->unique(['tenant_id', 'user_id', 'loyalty_program_id']);
            $table->unique(['tenant_id', 'public_id']);
            $table->index(['tenant_id', 'loyalty_program_id']);
            $table->index(['tenant_id', 'loyalty_program_id', 'status']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_accounts');
    }
};
