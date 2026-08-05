<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Expands loyalty_programs with lifecycle, public identity, currency/timezone,
 * and per-tenant code uniqueness. Replaces the legacy global `code` unique with
 * a composite (tenant_id, code) so multiple tenants may reuse program codes.
 *
 * Lifecycle status is persisted as a positive tinyInteger using the
 * LoyaltyProgramStatus mapping (1=draft ... 6=inactive). The legacy boolean
 * is_active is retained but mirrored into status; new code reads `status`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_programs', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable()->after('id');
            $table->tinyInteger('status')->unsigned()->default(1)->after('code'); // LoyaltyProgramStatus
            $table->tinyInteger('is_default')->unsigned()->default(0)->after('status'); // 0|1
            $table->timestamp('starts_at')->nullable()->after('points_expiry_days');
            $table->timestamp('ends_at')->nullable()->after('starts_at');
            $table->timestamp('wind_down_ends_at')->nullable()->after('ends_at');
            $table->string('timezone', 64)->default('UTC')->after('wind_down_ends_at');
            $table->foreignId('currency_id')->nullable()->after('timezone')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('current_rule_version_id')->nullable()->after('currency_id'); // FK added in version migration
            $table->json('metadata')->nullable()->after('current_rule_version_id');
        });

        // Backfill public_id for any legacy rows then enforce uniqueness.
        DB::table('loyalty_programs')->whereNull('public_id')->eachById(function ($program): void {
            DB::table('loyalty_programs')->where('id', $program->id)->update([
                'public_id' => (string) Str::uuid(),
                'status' => (int) $program->is_active === 1 ? 3 : 6,
            ]);
        });

        // MVP has exactly one default program per tenant. Prefer the oldest
        // active legacy program, falling back to the oldest program.
        DB::table('loyalty_programs')->select('tenant_id')->distinct()->orderBy('tenant_id')->get()
            ->each(function ($row): void {
                $defaultId = DB::table('loyalty_programs')
                    ->where('tenant_id', $row->tenant_id)
                    ->orderByDesc('is_active')
                    ->orderBy('id')
                    ->value('id');
                if ($defaultId !== null) {
                    DB::table('loyalty_programs')->where('id', $defaultId)->update(['is_default' => 1]);
                }
            });

        Schema::table('loyalty_programs', function (Blueprint $table): void {
            // Drop legacy global unique on code, replace with per-tenant unique.
            $table->dropUnique(['code']);
            $table->unique(['tenant_id', 'public_id']);
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'is_default', 'status']);
            $table->index(['tenant_id', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_programs', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'starts_at', 'ends_at']);
            $table->dropIndex(['tenant_id', 'is_default', 'status']);
            $table->dropIndex(['tenant_id', 'status']);
            $table->dropUnique(['tenant_id', 'code']);
            $table->dropUnique(['tenant_id', 'public_id']);
            $table->unique('code'); // restore legacy global unique

            if (collect(DB::connection()->getSchemaBuilder()->getColumnListing('loyalty_programs'))->contains('currency_id')) {
                $table->dropForeign(['currency_id']);
            }
            $table->dropColumn([
                'public_id', 'status', 'is_default', 'starts_at', 'ends_at',
                'wind_down_ends_at', 'timezone', 'currency_id',
                'current_rule_version_id', 'metadata',
            ]);
        });
    }
};
