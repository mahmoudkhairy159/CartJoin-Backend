<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkout_sessions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            // Historical references must survive cart cleanup and guest conversion.
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('cart_id');
            $table->uuid('purchase_cycle')->unique();
            $table->unsignedBigInteger('basket_version');
            $table->timestamp('expires_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->char('confirmation_hash', 64)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'user_id', 'id'], 'checkout_owner');
        });

        Schema::create('checkout_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->unsignedTinyInteger('operation');
            $table->char('key_hash', 64);
            $table->char('input_hash', 64);
            $table->foreignId('checkout_session_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'user_id', 'operation', 'key_hash'], 'checkout_request_unique');
        });

        Schema::table('invoices', function (Blueprint $table): void {
            // NULL is reserved for historical, non-cart and assisted-draft invoices.
            $table->uuid('checkout_session_id')->nullable()->unique();
            $table->foreign('checkout_session_id')->references('public_id')->on('checkout_sessions');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropForeign(['checkout_session_id']);
            $table->dropUnique(['checkout_session_id']);
            $table->dropColumn('checkout_session_id');
        });
        Schema::dropIfExists('checkout_keys');
        Schema::dropIfExists('checkout_sessions');
    }
};
