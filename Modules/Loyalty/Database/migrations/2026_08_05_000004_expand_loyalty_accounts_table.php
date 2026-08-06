<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Expands loyalty_accounts with public identity, status, reserved/qualifying/
 * tier/lock projections. Replaces uniqueness with (tenant_id,user_id,program_id)
 * after backfill makes loyalty_program_id non-null.
 *
 * status is a positive tinyInteger using LoyaltyAccountStatus (1=active...).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Backfill null program: assign the tenant's default/first program.
        DB::table('loyalty_accounts')->whereNull('loyalty_program_id')->eachById(function ($account): void {
            $program = DB::table('loyalty_programs')
                ->where('tenant_id', $account->tenant_id)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->first();
            if ($program) {
                DB::table('loyalty_accounts')->where('id', $account->id)->update([
                    'loyalty_program_id' => $program->id,
                ]);
            }
        });

        Schema::table('loyalty_accounts', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable()->after('id');
            $table->tinyInteger('status')->unsigned()->default(1)->after('loyalty_program_id'); // AccountStatus
            $table->bigInteger('reserved_points')->default(0)->after('points_balance');
            $table->bigInteger('qualifying_points')->default(0)->after('lifetime_points_earned');
            $table->bigInteger('qualifying_spend_minor')->default(0)->after('qualifying_points');
            $table->timestamp('tier_qualified_at')->nullable()->after('tier_id');
            $table->timestamp('tier_expires_at')->nullable()->after('tier_qualified_at');
            $table->unsignedInteger('lock_version')->default(0)->after('tier_expires_at');
            $table->timestamp('last_activity_at')->nullable()->after('lock_version');
        });

        DB::table('loyalty_accounts')->whereNull('public_id')->eachById(function ($account): void {
            DB::table('loyalty_accounts')->where('id', $account->id)->update(['public_id' => (string) Str::uuid()]);
        });

        if (DB::table('loyalty_accounts')->whereNull('loyalty_program_id')->exists()) {
            throw new RuntimeException('Cannot enforce loyalty account program ownership: one or more tenants have accounts but no loyalty program.');
        }

        // Legacy FK used ON DELETE SET NULL, which requires a nullable column.
        // Drop it before NOT NULL, then re-add as RESTRICT so programs with
        // accounts cannot be deleted.
        Schema::table('loyalty_accounts', function (Blueprint $table): void {
            $table->dropForeign(['loyalty_program_id']);
        });

        Schema::table('loyalty_accounts', function (Blueprint $table): void {
            $table->unsignedBigInteger('loyalty_program_id')->nullable(false)->change();
        });

        Schema::table('loyalty_accounts', function (Blueprint $table): void {
            $table->foreign('loyalty_program_id')
                ->references('id')
                ->on('loyalty_programs')
                ->restrictOnDelete();

            $table->dropUnique(['tenant_id', 'user_id']);
            $table->unique(['tenant_id', 'user_id', 'loyalty_program_id']);
            $table->unique(['tenant_id', 'public_id']);
            $table->index(['tenant_id', 'loyalty_program_id', 'status']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_accounts', function (Blueprint $table): void {
            $table->dropForeign(['loyalty_program_id']);
            $table->dropIndex(['tenant_id', 'status']);
            $table->dropIndex(['tenant_id', 'loyalty_program_id', 'status']);
            $table->dropUnique(['tenant_id', 'public_id']);
            $table->dropUnique(['tenant_id', 'user_id', 'loyalty_program_id']);
            $table->unique(['tenant_id', 'user_id']);

            $table->dropColumn([
                'public_id', 'status', 'reserved_points', 'qualifying_points',
                'qualifying_spend_minor', 'tier_qualified_at', 'tier_expires_at',
                'lock_version', 'last_activity_at',
            ]);
        });

        Schema::table('loyalty_accounts', function (Blueprint $table): void {
            $table->unsignedBigInteger('loyalty_program_id')->nullable()->change();
        });

        Schema::table('loyalty_accounts', function (Blueprint $table): void {
            $table->foreign('loyalty_program_id')
                ->references('id')
                ->on('loyalty_programs')
                ->nullOnDelete();
        });
    }
};
