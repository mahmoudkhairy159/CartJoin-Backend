<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_application_source_state', function (Blueprint $t): void {
            $t->unsignedTinyInteger('id')->primary();
            $t->timestamp('recorded_at', 6);
        });
        DB::table('merchant_application_source_state')->insert(['id' => 1, 'recorded_at' => now()->utc()->format('Y-m-d H:i:s.u')]);
        Schema::create('merchant_application_legacy', function (Blueprint $t): void {
            $t->unsignedBigInteger('application_id')->primary();
            $t->timestamp('recorded_at', 6);
        });
        foreach (DB::table('merchant_applications')->orderBy('id')->lazyById(200) as $application) {
            DB::table('merchant_application_legacy')->insert(['application_id' => $application->id, 'recorded_at' => now()->utc()->format('Y-m-d H:i:s.u')]);
        }
        // Pre-provision applications are global. Never automatically tenant-scope this hybrid ledger.
        Schema::create('merchant_application_lifecycle_events', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('application_id');
            $t->unsignedTinyInteger('kind');
            $t->unsignedBigInteger('tenant_id')->nullable();
            $t->unsignedTinyInteger('requested_mode')->nullable();
            $t->unsignedBigInteger('requested_plan_id')->nullable();
            $t->unsignedBigInteger('approved_plan_id')->nullable();
            $t->tinyInteger('is_test')->default(0);
            $t->timestamp('occurred_at', 6);
            $t->timestamp('recorded_at', 6);
            $t->unique(['application_id', 'kind']);
            $t->index(['kind', 'occurred_at', 'id'], 'merchant_application_inception');
            $t->index(['tenant_id', 'application_id', 'kind'], 'merchant_application_binding');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_application_lifecycle_events');
        Schema::dropIfExists('merchant_application_legacy');
        Schema::dropIfExists('merchant_application_source_state');
    }
};
