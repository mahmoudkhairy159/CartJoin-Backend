<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tighten core_configs integrity:
     * - `key` is the logical primary address of every config row and is always
     *   written by CoreConfigSeeder/updateConfigs(); make it NOT NULL to match.
     * - Drop orphaned keys retired from the registry (credentials/test-mode
     *   group) so the NOT NULL + unique constraint applies to live rows only.
     */
    public function up(): void
    {
        // Remove rows whose key no longer exists in the registry before
        // tightening constraints (defensive: seeder pruning covers fresh seeds).
        $registered = array_keys(config('core_config') ?? []);
        if ($registered !== []) {
            DB::table('core_configs')->whereNotIn('key', $registered)->delete();
        } else {
            // Registry unavailable at migration time (rare); retire the known
            // removed keys explicitly so the constraint change is safe.
            DB::table('core_configs')->whereIn('key', [
                'map_iframe',
                'google_maps_api_key',
                'google_recaptcha_api_key',
                'google_analytics_clint_id',
                'mobile_app_client_test_mode',
                'mobile_app_client_android_test_version',
                'mobile_app_client_ios_test_version',
            ])->delete();
        }

        Schema::table('core_configs', function (Blueprint $table) {
            $table->string('key')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('core_configs', function (Blueprint $table) {
            $table->string('key')->nullable()->change();
        });
    }
};
