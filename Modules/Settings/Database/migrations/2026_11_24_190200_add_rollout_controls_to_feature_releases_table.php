<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feature_releases', function (Blueprint $table): void {
            $table->unsignedTinyInteger('completed')->default(0);
            $table->json('quarantined_tenant_ids')->nullable();
        });

        Schema::create('feature_release_tenants', function (Blueprint $table): void {
            $table->foreignId('feature_release_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('decision');
            $table->primary(['feature_release_id', 'tenant_id']);
        });

        Schema::create('feature_release_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('feature_release_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('revision');
            $table->json('before_policy');
            $table->json('after_policy');
            $table->timestamp('created_at');
            $table->unique(['feature_release_id', 'revision'], 'release_snapshots_revision_unique');
        });

        Schema::create('feature_release_rollouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('feature_release_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('status');
            $table->unsignedTinyInteger('approval_required')->default(0);
            $table->unsignedTinyInteger('immediate')->default(0);
            $table->foreignId('requested_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('reason', 500);
            $table->json('baseline_policy');
            $table->dateTime('next_stage_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('last_error')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_stage_at']);
        });

        Schema::create('feature_release_stages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('feature_release_rollout_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->dateTime('scheduled_at');
            $table->dateTime('applied_at')->nullable();
            $table->json('policy');
            $table->unique(['feature_release_rollout_id', 'position'], 'release_stages_position_unique');
        });

        DB::table('feature_releases')->insert([
            'key' => 'storefront.catalog-quick-filters', 'enabled' => 0, 'percentage' => 0,
            'tenant_ids' => '[]', 'managed' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('feature_releases')->orderBy('id')->chunkById(100, function ($releases): void {
            foreach ($releases as $release) {
                $configured = json_decode($release->tenant_ids, true, flags: JSON_THROW_ON_ERROR);
                $existing = DB::table('tenants')->where('is_active', 1)->whereIn('id', $configured)
                    ->orderBy('id')->pluck('id')->map('intval')->all();
                foreach ($existing as $tenantId) {
                    DB::table('feature_release_tenants')->insert([
                        'feature_release_id' => $release->id, 'tenant_id' => $tenantId, 'decision' => 1,
                    ]);
                }
                DB::table('feature_releases')->where('id', $release->id)->update([
                    'quarantined_tenant_ids' => json_encode(array_values(array_diff($configured, $existing)), JSON_THROW_ON_ERROR),
                ]);
                $policy = json_encode([
                    'tenant_ids' => $existing, 'excluded_tenant_ids' => [], 'enabled' => (bool) $release->enabled,
                    'percentage' => (int) $release->percentage, 'owner' => $release->owner,
                    'expires_at' => $release->expires_at === null ? null : Date::parse($release->expires_at)->utc()->toIso8601String(),
                    'managed' => (bool) $release->managed, 'completed' => false,
                ], JSON_THROW_ON_ERROR);
                $revision = DB::table('setting_revision_heads')->where('scope_key', 'feature-release:'.$release->key)
                    ->whereNull('tenant_id')->value('revision') ?? 0;
                DB::table('feature_release_snapshots')->insert([
                    'feature_release_id' => $release->id, 'revision' => $revision,
                    'before_policy' => $policy, 'after_policy' => $policy, 'created_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_release_stages');
        Schema::dropIfExists('feature_release_rollouts');
        Schema::dropIfExists('feature_release_snapshots');
        Schema::dropIfExists('feature_release_tenants');
        DB::table('feature_releases')->where('key', 'storefront.catalog-quick-filters')->delete();

        Schema::table('feature_releases', function (Blueprint $table): void {
            $table->dropColumn(['completed', 'quarantined_tenant_ids']);
        });
    }
};
