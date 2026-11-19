<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_statement_rollout', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->dateTime('recorded_at', 6);
        });
        Schema::create('merchant_statement_origins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('statement_id');
            $table->json('expected_document');
            $table->dateTime('recorded_at', 6);
            $table->unique(['tenant_id', 'statement_id']);
            $table->index(['tenant_id', 'vendor_id', 'id']);
        });
        Schema::create('merchant_statement_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('statement_id');
            $table->string('calculation_hash', 64);
            $table->unsignedTinyInteger('is_test');
            $table->unsignedTinyInteger('provenance_known');
            $table->dateTime('occurred_at', 6);
            $table->dateTime('recorded_at', 6);
            $table->unique(['tenant_id', 'statement_id']);
            $table->index(['tenant_id', 'vendor_id', 'occurred_at'], 'merchant_statement_first_scope');
        });
        DB::table('merchant_statement_rollout')->insert(['id' => 1,
            'recorded_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u')]);
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_statement_reconciliations');
        Schema::dropIfExists('merchant_statement_origins');
        Schema::dropIfExists('merchant_statement_rollout');
    }
};
