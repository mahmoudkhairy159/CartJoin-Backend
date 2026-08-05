<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_accounts', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');

            $table->unsignedBigInteger('loyalty_program_id')->nullable();
            $table->foreign('loyalty_program_id')->references('id')->on('loyalty_programs')->onDelete('set null');

            $table->unsignedBigInteger('tier_id')->nullable();
            $table->foreign('tier_id')->references('id')->on('loyalty_tiers')->onDelete('set null');

            $table->bigInteger('points_balance')->default(0);
            $table->bigInteger('lifetime_points_earned')->default(0);

            $table->timestamps();

            $table->unique(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'loyalty_program_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_accounts');
    }
};
