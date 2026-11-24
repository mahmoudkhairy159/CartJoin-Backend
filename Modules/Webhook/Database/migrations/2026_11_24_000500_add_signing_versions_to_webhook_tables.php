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
            $table->unsignedInteger('secret_version')->default(1);
            $table->text('previous_secret')->nullable();
            $table->timestamp('previous_secret_expires_at')->nullable();
        });
        Schema::table('tenant_webhook_delivery_attempts', function (Blueprint $table): void {
            $table->timestamp('signed_at')->nullable();
            $table->unsignedInteger('signing_key_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenant_webhook_delivery_attempts', function (Blueprint $table): void {
            $table->dropColumn(['signed_at', 'signing_key_version']);
        });
        Schema::table('tenant_webhooks', function (Blueprint $table): void {
            $table->dropColumn(['secret_version', 'previous_secret', 'previous_secret_expires_at']);
        });
    }
};
