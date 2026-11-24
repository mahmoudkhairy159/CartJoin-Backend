<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->char('event_key', 64);
            $table->string('event_type');
            $table->timestamp('occurred_at');
            $table->longText('snapshot');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'event_key']);
            $table->index(['tenant_id', 'published_at', 'id'], 'twe_pending');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_webhook_events');
    }
};
