<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_reconciliation_runs', function (Blueprint $table): void {
            $table->unsignedSmallInteger('ownership_source_index')->default(0);
            $table->unsignedBigInteger('ownership_cursor')->default(0);
            $table->json('source_limits')->nullable();
            $table->unsignedBigInteger('source_cursor')->default(0);
            $table->unsignedBigInteger('last_order_id')->nullable();
            $table->unsignedBigInteger('unowned_sources')->default(0);
        });
        Schema::create('wallet_reconciliation_run_findings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('run_id')->constrained('wallet_reconciliation_runs')->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('wallet_reconciliation_cases')->restrictOnDelete();
            $table->char('evidence_hash', 64)->nullable();
            $table->timestamp('detected_at');
            $table->unique(['tenant_id', 'run_id', 'case_id'], 'wallet_run_finding_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_reconciliation_run_findings');
        Schema::table('wallet_reconciliation_runs', fn (Blueprint $table) => $table->dropColumn(['ownership_source_index', 'ownership_cursor', 'source_limits', 'source_cursor', 'last_order_id', 'unowned_sources']));
    }
};
