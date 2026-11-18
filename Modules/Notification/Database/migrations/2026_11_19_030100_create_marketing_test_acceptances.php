<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_test_acceptances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->char('delivery_key', 64);
            $table->tinyInteger('channel');
            $table->text('encrypted_payload')->nullable();
            $table->timestamp('accepted_at');
            $table->timestamp('expires_at');
            $table->unique(['tenant_id', 'delivery_key'], 'marketing_test_acceptance_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_test_acceptances');
    }
};
