<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ARCHIVE = 'feature_flag_duplicate_archive';

    private const INDEX = 'feature_flags_platform_scope_unique';

    public function up(): void
    {
        if (! Schema::hasTable(self::ARCHIVE)) {
            Schema::create(self::ARCHIVE, function (Blueprint $table): void {
                $table->unsignedBigInteger('id')->primary();
                $table->string('key');
                $table->unsignedTinyInteger('is_enabled');
                $table->nullableMorphs('created_by', 'flag_archive_created_by_idx');
                $table->nullableMorphs('updated_by', 'flag_archive_updated_by_idx');
                $table->timestamps();
            });
        }

        DB::transaction(function (): void {
            $duplicateGroups = DB::table('feature_flags')->whereNull('tenant_id')->select('key')
                ->selectRaw('MIN(id) AS retained_id')->groupBy('key')->havingRaw('COUNT(*) > 1')->get();

            foreach ($duplicateGroups as $group) {
                $key = $group->key;
                DB::table('feature_flags')->whereNull('tenant_id')->where('key', $key)
                    ->where('id', '!=', $group->retained_id)->lockForUpdate()->chunkById(200, function ($duplicates): void {
                        DB::table(self::ARCHIVE)->insertOrIgnore($duplicates->map(function ($duplicate): array {
                            $data = (array) $duplicate;
                            unset($data['tenant_id'], $data['platform_scope']);

                            return $data;
                        })->all());

                        DB::table('feature_flags')->whereIn('id', $duplicates->pluck('id'))->delete();
                    });
            }
        });

        if (! Schema::hasColumn('feature_flags', 'platform_scope')) {
            Schema::table('feature_flags', function (Blueprint $table): void {
                // Tenant overrides retain the existing (tenant_id, key) index.
                $table->unsignedTinyInteger('platform_scope')->nullable()
                    ->virtualAs('CASE WHEN tenant_id IS NULL THEN 1 ELSE NULL END');
            });
        }
        if (! Schema::hasIndex('feature_flags', self::INDEX)) {
            Schema::table('feature_flags', fn (Blueprint $table) => $table->unique(['key', 'platform_scope'], self::INDEX));
        }
    }

    public function down(): void
    {
        Schema::table('feature_flags', fn (Blueprint $table) => $table->dropUnique(self::INDEX));
        Schema::table('feature_flags', fn (Blueprint $table) => $table->dropColumn('platform_scope'));

        DB::table(self::ARCHIVE)->chunkById(200, function ($archived): void {
            DB::table('feature_flags')->insert($archived->map(fn ($row): array => (array) $row + ['tenant_id' => null])->all());
        });
        Schema::dropIfExists(self::ARCHIVE);
    }
};
