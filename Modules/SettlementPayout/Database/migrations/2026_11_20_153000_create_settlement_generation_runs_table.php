<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settlement_generation_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->dateTime('period_start');
            $table->dateTime('period_end');
            $table->string('timezone', 64);
            $table->unsignedBigInteger('requested_by_id');
            $table->unsignedTinyInteger('status');
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('settlement_id')->nullable()->constrained('settlements')->nullOnDelete();
            $table->string('reason', 100)->nullable();
            $table->json('blocking_source')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'vendor_id', 'currency_id', 'period_start', 'period_end'], 'settlement_close_window_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settlement_generation_runs');
    }
};
