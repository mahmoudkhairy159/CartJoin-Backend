<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\TenantAdmin\App\Models\TenantAdmin;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_accounts', function (Blueprint $table): void {
            $table->timestamp('compliance_frozen_at')->nullable();
            $table->timestamp('tenant_frozen_at')->nullable();
        });
        // Historical freezes without attributable tenant evidence require platform review.
        DB::table('wallet_accounts')->where('status', 2)->where('status_changed_by_type', TenantAdmin::class)
            ->update(['tenant_frozen_at' => DB::raw('COALESCE(frozen_at, updated_at, CURRENT_TIMESTAMP)')]);
        DB::table('wallet_accounts')->where('status', 2)->whereNull('tenant_frozen_at')
            ->update(['compliance_frozen_at' => DB::raw('COALESCE(frozen_at, updated_at, CURRENT_TIMESTAMP)')]);
        Schema::create('wallet_reconciliation_runs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('request_key', 80);
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedBigInteger('cursor')->default(0);
            $table->unsignedBigInteger('last_account_id')->default(0);
            $table->unsignedBigInteger('scanned_accounts')->default(0);
            $table->unsignedBigInteger('mismatched_accounts')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'request_key']);
        });
        Schema::table('wallet_reconciliation_cases', function (Blueprint $table): void {
            $table->unsignedInteger('revision')->default(1);
            $table->char('evidence_hash', 64)->nullable();
        });
        Schema::create('wallet_reconciliation_case_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('wallet_reconciliation_cases')->restrictOnDelete();
            $table->string('action', 40);
            $table->uuid('request_key')->nullable();
            $table->char('payload_hash', 64)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->json('evidence');
            $table->timestamp('created_at');
            $table->unique(['tenant_id','request_key'], 'wallet_case_command_unique');
            $table->index(['tenant_id','case_id','id']);
        });
        Schema::table('wallet_exports', function (Blueprint $table): void {
            $table->uuid('lease_token')->nullable();
            $table->uuid('reconciliation_run_public_id')->nullable();
            $table->unsignedTinyInteger('truncated')->default(0);
            $table->timestamp('cutoff_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('wallet_exports', fn (Blueprint $table) => $table->dropColumn(['lease_token','reconciliation_run_public_id','truncated','cutoff_at']));
        Schema::dropIfExists('wallet_reconciliation_case_events');
        Schema::table('wallet_reconciliation_cases', fn (Blueprint $table) => $table->dropColumn(['revision','evidence_hash']));
        Schema::dropIfExists('wallet_reconciliation_runs');
        Schema::table('wallet_accounts', fn (Blueprint $table) => $table->dropColumn(['compliance_frozen_at','tenant_frozen_at']));
    }
};
