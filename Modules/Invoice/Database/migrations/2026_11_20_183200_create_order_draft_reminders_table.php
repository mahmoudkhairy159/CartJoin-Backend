<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_draft_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('order_draft_id')->unique()->constrained('order_drafts')->cascadeOnDelete();
            $table->timestamp('scheduled_for');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('suppressed_at')->nullable();
            $table->timestamps();
            $table->index(['sent_at', 'suppressed_at', 'scheduled_for', 'id'], 'order_draft_reminders_due');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_draft_reminders');
    }
};
