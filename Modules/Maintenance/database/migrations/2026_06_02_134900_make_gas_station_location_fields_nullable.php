<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite column nullability changes require table rebuild.
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        // Drop FKs then alter columns to nullable.
        DB::statement('ALTER TABLE gas_stations DROP FOREIGN KEY gas_stations_state_id_foreign');
        DB::statement('ALTER TABLE gas_stations DROP FOREIGN KEY gas_stations_city_id_foreign');

        DB::statement('ALTER TABLE gas_stations MODIFY state_id BIGINT UNSIGNED NULL');
        DB::statement('ALTER TABLE gas_stations MODIFY city_id BIGINT UNSIGNED NULL');
        DB::statement('ALTER TABLE gas_stations MODIFY address VARCHAR(255) NULL');

        // Re-add FKs with nullOnDelete behavior to align with nullable columns.
        DB::statement('ALTER TABLE gas_stations ADD CONSTRAINT gas_stations_state_id_foreign FOREIGN KEY (state_id) REFERENCES states(id) ON DELETE SET NULL');
        DB::statement('ALTER TABLE gas_stations ADD CONSTRAINT gas_stations_city_id_foreign FOREIGN KEY (city_id) REFERENCES cities(id) ON DELETE SET NULL');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement('ALTER TABLE gas_stations DROP FOREIGN KEY gas_stations_state_id_foreign');
        DB::statement('ALTER TABLE gas_stations DROP FOREIGN KEY gas_stations_city_id_foreign');

        DB::statement('ALTER TABLE gas_stations MODIFY state_id BIGINT UNSIGNED NOT NULL');
        DB::statement('ALTER TABLE gas_stations MODIFY city_id BIGINT UNSIGNED NOT NULL');
        DB::statement('ALTER TABLE gas_stations MODIFY address VARCHAR(255) NOT NULL');

        DB::statement('ALTER TABLE gas_stations ADD CONSTRAINT gas_stations_state_id_foreign FOREIGN KEY (state_id) REFERENCES states(id) ON DELETE CASCADE');
        DB::statement('ALTER TABLE gas_stations ADD CONSTRAINT gas_stations_city_id_foreign FOREIGN KEY (city_id) REFERENCES cities(id) ON DELETE CASCADE');
    }
};
