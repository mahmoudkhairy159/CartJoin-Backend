<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Commission\App\Enums\CommissionRuleStatus;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Core\App\Models\ImportJob;
use Modules\Coupon\App\Models\Coupon;
use Tests\TestCase;

final class NumericEnumMigrationTest extends TestCase
{
    public function test_legacy_rows_round_trip_with_indexes_children_and_wire_names(): void
    {
        $mysqlSchema = getenv('CARTJOIN_ENUM_TEST_SCHEMA');
        $driver = $mysqlSchema ? 'mysql' : 'sqlite';
        $settings = config("database.connections.$driver");
        $settings['database'] = $mysqlSchema ?: ':memory:';
        $settings['prefix'] = 'cj_enum_'.bin2hex(random_bytes(6)).'_';
        config(['database.connections.enum_fixture' => $settings]);
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('enum_fixture');

        $tables = [
            'upload_sessions' => ['status' => ['open', 'committed', 'rolled_back', 'expired']],
            'import_jobs' => ['status' => ['queued', 'previewing', 'processing', 'completed', 'failed', 'cancelled']],
            'export_jobs' => ['status' => ['queued', 'processing', 'completed', 'failed', 'expired']],
            'coupons' => ['type' => ['percentage', 'fixed', 'free_shipping']],
            'commission_rules' => ['type' => ['percentage', 'fixed'], 'status' => ['active', 'inactive']],
        ];
        $created = [];
        try {
            foreach ($tables as $table => $columns) {
                Schema::create($table, function (Blueprint $blueprint) use ($columns): void {
                    $blueprint->id();
                    foreach ($columns as $column => $names) {
                        $blueprint->enum($column, $names)->default($names[0])->index();
                    }
                });
                $created[] = $table;
                foreach ($columns as $column => $names) {
                    foreach ($names as $name) {
                        DB::table($table)->insert([$column => $name]);
                    }
                }
            }
            Schema::create('enum_child', function (Blueprint $table): void {
                $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnDelete();
            });
            $created[] = 'enum_child';
            DB::table('enum_child')->insert(['coupon_id' => 1]);
            $migrations = [
                require base_path('Modules/Core/Database/migrations/2026_11_18_160000_normalize_core_journal_statuses.php'),
                require base_path('Modules/Coupon/Database/migrations/2026_11_18_161000_normalize_coupon_types.php'),
                require base_path('Modules/Commission/Database/migrations/2026_11_18_161000_normalize_commission_rule_enums.php'),
            ];
            $before = [];
            foreach ($tables as $table => $columns) {
                foreach ($columns as $column => $names) {
                    $before[$table][$column] = DB::table($table)->orderBy('id')->pluck($column)->all();
                }
            }
            foreach ($migrations as $migration) {
                $migration->up();
            }
            foreach ($tables as $table => $columns) {
                foreach ($columns as $column => $names) {
                    $ids = array_map(fn (string $name): int => array_search($name, $names, true) + 1, $before[$table][$column]);
                    $this->assertSame($ids, DB::table($table)->orderBy('id')->pluck($column)->all());
                    $this->assertTrue(Schema::hasIndex($table, [$column]));
                }
            }
            $this->assertSame(1, DB::table('enum_child')->count());
            $this->assertSame('queued', ImportJob::withoutGlobalScopes()->firstOrFail()->status);
            $this->assertSame('percentage', Coupon::withoutGlobalScopes()->firstOrFail()->type);
            $rule = CommissionRule::withoutGlobalScopes()->firstOrFail();
            $this->assertSame(CommissionRuleStatus::ACTIVE, $rule->status);
            $this->assertSame('active', $rule->toArray()['status']);

            foreach (array_reverse($migrations) as $migration) {
                $migration->down();
            }
            foreach ($before as $table => $columns) {
                foreach ($columns as $column => $names) {
                    $this->assertSame($names, DB::table($table)->orderBy('id')->pluck($column)->all());
                }
            }
            $this->assertSame(1, DB::table('enum_child')->count());
        } finally {
            foreach (array_reverse($created) as $table) {
                Schema::drop($table);
            }
            DB::purge('enum_fixture');
            DB::setDefaultConnection($previous);
        }
    }
}
