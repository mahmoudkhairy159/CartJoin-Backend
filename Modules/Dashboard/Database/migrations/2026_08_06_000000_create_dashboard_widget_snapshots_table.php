<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_widget_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('actor_id');
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->string('guard', 32);
            $table->string('widget_key', 64);
            $table->string('period', 16);
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->json('payload');
            $table->timestamp('generated_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['guard', 'actor_id', 'tenant_id', 'vendor_id', 'widget_key', 'period', 'currency_id'], 'dashboard_snapshot_scope_unique');
            $table->index(['tenant_id', 'widget_key', 'period']);
            $table->index(['vendor_id', 'tenant_id', 'widget_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_widget_snapshots');
    }
};
