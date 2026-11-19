<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_notices', function (Blueprint $table): void {
            $table->unsignedTinyInteger('email_requested')->default(0);
        });

        Schema::create('subscription_notice_settings', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->primary('tenant_id');
            $table->unsignedTinyInteger('mode')->default(1);
            $table->timestamps();
        });

        Schema::create('subscription_notice_delegates', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('admin_id')->constrained('tenant_admins')->cascadeOnDelete();
            $table->primary(['tenant_id', 'admin_id']);
            $table->timestamps();
        });

        Schema::create('subscription_notice_addresses', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('admin_id')->constrained('tenant_admins')->cascadeOnDelete();
            $table->primary(['tenant_id', 'admin_id']);
            $table->char('address_hash', 64);
            $table->uuid('challenge_id')->nullable();
            $table->string('challenge_hash')->nullable();
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_notice_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('notice_id')->constrained('subscription_notices')->cascadeOnDelete();
            $table->unsignedBigInteger('admin_id');
            $table->unsignedTinyInteger('channel');
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->char('address_hash', 64)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'notice_id', 'admin_id', 'channel'], 'subscription_notice_delivery_recipient');
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_notice_deliveries');
        Schema::dropIfExists('subscription_notice_addresses');
        Schema::dropIfExists('subscription_notice_delegates');
        Schema::dropIfExists('subscription_notice_settings');

        Schema::table('subscription_notices', function (Blueprint $table): void {
            $table->dropColumn('email_requested');
        });
    }
};
