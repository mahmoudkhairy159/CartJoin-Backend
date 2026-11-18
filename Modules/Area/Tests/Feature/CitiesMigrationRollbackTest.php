<?php

declare(strict_types=1);

namespace Modules\Area\Tests\Feature;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * REQ-023-001 / US1 — Cities migration rollback correctness.
 *
 * Constitution Principle V (Migration Discipline): every migration MUST have
 * a matching down() that reverses it. The Cities table migration's down()
 * previously targeted 'countries' to drop foreign keys/indexes that actually
 * belong to 'cities', which threw an error on rollback.
 *
 * This test exercises the corrected down() against a real SQLite database and
 * asserts that:
 *   1. Rolling the Cities migration back completes without error.
 *   2. The 'cities' table is gone after rollback.
 *   3. The 'countries' table (and 'states') are untouched by this rollback.
 */
class CitiesMigrationRollbackTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Locate the create_cities_table migration file path across module migration paths.
     */
    private function citiesMigrationPath(): string
    {
        /** @var Migrator $migrator */
        $migrator = app('migrator');

        foreach ($migrator->paths() as $path) {
            $candidate = $path.'/2024_03_02_122413_create_cities_table.php';
            if (file_exists($candidate)) {
                return $candidate;
            }
        }

        $this->fail('Could not locate the create_cities_table migration in registered module migration paths.');
    }

    public function test_cities_migration_down_does_not_throw_and_drops_only_cities(): void
    {
        // RefreshDatabase has already run up() for every migration, so the
        // geography tables exist. Seed a country + state + city row to prove the
        // rollback operates against a populated schema (not an empty edge case).
        $this->assertTrue(Schema::hasTable('countries'));
        $this->assertTrue(Schema::hasTable('states'));
        $this->assertTrue(Schema::hasTable('cities'));

        \DB::table('countries')->insert([
            'code' => 'US',
            'phone_code' => '1',
            'longitude' => '0.0000000',
            'latitude' => '0.0000000',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $countryId = \DB::table('countries')->where('code', 'US')->value('id');

        \DB::table('states')->insert([
            'country_id' => $countryId,
            'code' => 'CA',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $stateId = \DB::table('states')->where('country_id', $countryId)->value('id');

        \DB::table('cities')->insert([
            'state_id' => $stateId,
            'country_id' => $countryId,
            'longitude' => '-118.2436830',
            'latitude' => '34.0522350',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The bug under test: down() previously threw while attempting to drop
        // FKs/indexes on the 'countries' table. Asserting no exception escapes
        // is the core regression guard.
        $migrator = app('migrator');
        $migrator->rollback($this->citiesMigrationPath());

        // down() must have dropped the 'cities' table.
        $this->assertFalse(
            Schema::hasTable('cities'),
            'Cities table should be dropped by the create_cities_table down().'
        );

        // down() must NOT have touched 'countries' or 'states' (those are owned
        // by their own migrations; this rollback is scoped to cities only).
        $this->assertTrue(
            Schema::hasTable('countries'),
            'Countries table must be untouched by the Cities migration rollback.'
        );
        $this->assertTrue(
            Schema::hasTable('states'),
            'States table must be untouched by the Cities migration rollback.'
        );

        // And the seeded country row must still be present.
        $this->assertSame(1, \DB::table('countries')->where('code', 'US')->count());
    }

    public function test_cities_migration_is_reversible_after_rollback(): void
    {
        // A correct down() should leave the database in a state where up() can
        // run again cleanly (full reversibility, Principle V).
        $migrator = app('migrator');
        $path = $this->citiesMigrationPath();

        $migrator->rollback($path);
        $this->assertFalse(Schema::hasTable('cities'));

        $migrator->run($path);
        $this->assertTrue(Schema::hasTable('cities'));
    }
}
