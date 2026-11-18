<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_report_snapshots', function (Blueprint $table) {
            $table->id();

            // tenant_id nullable — NULL = platform-wide snapshot
            $table->unsignedBigInteger('tenant_id')->nullable();

            $table->string('report_type');
            $table->string('period_granularity', 20)->default('daily'); // daily|weekly|monthly
            $table->date('period_start');
            $table->date('period_end');
            $table->json('data');

            $table->timestamp('generated_at')->nullable();

            $table->timestamps();

            // Explicit short names — auto-generated names exceed MySQL's 64-char identifier limit.
            $table->index(['tenant_id', 'report_type', 'period_start'], 'crs_tenant_type_period_idx');
            $table->index(['tenant_id', 'period_granularity'], 'crs_tenant_granularity_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_report_snapshots');
    }
};
