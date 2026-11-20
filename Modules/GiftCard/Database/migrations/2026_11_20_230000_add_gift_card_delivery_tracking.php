<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gift_cards', function (Blueprint $table): void {
            $table->unsignedSmallInteger('code_digest_version')->default(1);
            $table->string('issue_fingerprint', 64)->nullable();
        });

        Schema::create('gift_card_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('gift_card_id')->constrained('gift_cards')->cascadeOnDelete();
            $table->uuid('public_id');
            $table->unsignedInteger('generation');
            $table->tinyInteger('status')->default(1);
            $table->text('delivery_secret')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->uuid('lease_token')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('failure_code', 60)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'public_id']);
            $table->unique(['gift_card_id', 'generation']);
            $table->index(['tenant_id', 'status', 'available_at'], 'gift_card_delivery_due');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_deliveries');
        Schema::table('gift_cards', function (Blueprint $table): void {
            $table->dropColumn(['code_digest_version', 'issue_fingerprint']);
        });
    }
};
