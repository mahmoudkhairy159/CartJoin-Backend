<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_webhooks', function (Blueprint $table): void {
            $table->unsignedBigInteger('destination_generation')->default(1);
        });
        Schema::table('tenant_webhook_deliveries', function (Blueprint $table): void {
            // Existing deliveries have no reliable destination history.
            $table->unsignedBigInteger('destination_generation')->nullable();
            $table->string('cancellation_reason')->nullable();
        });
        Schema::table('tenant_webhook_delivery_attempts', function (Blueprint $table): void {
            $table->string('destination_origin')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenant_webhook_delivery_attempts', function (Blueprint $table): void {
            $table->dropColumn('destination_origin');
        });
        Schema::table('tenant_webhook_deliveries', function (Blueprint $table): void {
            $table->dropColumn(['destination_generation', 'cancellation_reason']);
        });
        Schema::table('tenant_webhooks', function (Blueprint $table): void {
            $table->dropColumn('destination_generation');
        });
    }
};
