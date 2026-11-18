<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('carts', function (Blueprint $table): void {
            $table->unsignedBigInteger('buyer_action_revision')->default(0);
            $table->timestamp('buyer_action_at')->nullable();
            $table->tinyInteger('buyer_action_is_test')->default(1);
        });
        Schema::create('cart_recovery_work', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('cart_id'); // Retained source reference after cart expiry/deletion.
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('action_revision');
            $table->timestamp('action_at');
            $table->tinyInteger('source_is_test');
            $table->tinyInteger('channel');
            $table->char('cart_fingerprint', 64);
            $table->char('contact_fingerprint', 64)->nullable();
            $table->string('consent_notice_version', 30);
            $table->tinyInteger('status')->default(1);
            $table->tinyInteger('reason_code')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('deadline_at');
            $table->timestamp('accepted_test_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'cart_id', 'action_revision', 'channel'], 'cart_recovery_episode_channel');
            $table->index(['tenant_id', 'status', 'available_at'], 'cart_recovery_due');
        });
        Schema::create('cart_recovery_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('work_id')->constrained('cart_recovery_work')->cascadeOnDelete();
            $table->tinyInteger('action'); // 1 delivery attempt, 2 operator retry.
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('error_class', 180)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_recovery_actions');
        Schema::dropIfExists('cart_recovery_work');
        Schema::table('carts', fn (Blueprint $table) => $table->dropColumn(['buyer_action_revision', 'buyer_action_at', 'buyer_action_is_test']));
    }
};
