<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gift_card_policies', function (Blueprint $table): void {
            $table->decimal('approval_threshold', 10, 2)->nullable();
        });

        Schema::create('gift_card_staff_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('public_id');
            $table->foreignId('gift_card_id')->nullable()->constrained('gift_cards')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->unsignedBigInteger('requested_by_id');
            $table->unsignedBigInteger('reviewed_by_id')->nullable();
            $table->tinyInteger('action');
            $table->tinyInteger('status')->default(1);
            $table->decimal('amount', 10, 2);
            $table->string('reason', 500);
            $table->string('review_reason', 500)->nullable();
            $table->string('idempotency_key');
            $table->char('fingerprint', 64);
            $table->text('payload');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'public_id'], 'gc_approval_tenant_public_unique');
            $table->unique(['tenant_id', 'action', 'idempotency_key'], 'gc_approval_tenant_key');
            $table->index(['tenant_id', 'status', 'id'], 'gc_approval_tenant_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_staff_approvals');
        Schema::table('gift_card_policies', function (Blueprint $table): void {
            $table->dropColumn('approval_threshold');
        });
    }
};
