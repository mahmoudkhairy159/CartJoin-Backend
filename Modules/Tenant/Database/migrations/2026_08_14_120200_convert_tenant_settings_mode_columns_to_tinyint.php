<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Tenant\App\Enums\MarketplaceMode;
use Modules\Tenant\App\Enums\TaxMode;

/**
 * DATA-001: `tax_mode`/`marketplace_mode` were database-native `enum`
 * columns. Project convention requires closed sets to be integer-backed PHP
 * enums stored as tinyInteger. Every row's existing string value is
 * preserved through the int mapping — the model's cast layer
 * (TaxModeCast/MarketplaceModeCast) keeps every external consumer reading
 * the same legacy string it always has.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->tinyInteger('tax_mode_int')->default(TaxMode::NONE->value)->after('tax_mode');
            $table->tinyInteger('marketplace_mode_int')->default(MarketplaceMode::MULTI_VENDOR->value)->after('marketplace_mode');
        });

        DB::table('tenant_settings')->select(['id', 'tax_mode', 'marketplace_mode'])
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('tenant_settings')->where('id', $row->id)->update([
                        'tax_mode_int' => TaxMode::fromLegacy((string) $row->tax_mode)->value,
                        'marketplace_mode_int' => MarketplaceMode::fromLegacy((string) $row->marketplace_mode)->value,
                    ]);
                }
            });

        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->dropColumn(['tax_mode', 'marketplace_mode']);
        });

        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->renameColumn('tax_mode_int', 'tax_mode');
            $table->renameColumn('marketplace_mode_int', 'marketplace_mode');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->string('tax_mode_str')->default('none')->after('tax_mode');
            $table->string('marketplace_mode_str')->default('multi_vendor')->after('marketplace_mode');
        });

        DB::table('tenant_settings')->select(['id', 'tax_mode', 'marketplace_mode'])
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('tenant_settings')->where('id', $row->id)->update([
                        'tax_mode_str' => TaxMode::from((int) $row->tax_mode)->toLegacy(),
                        'marketplace_mode_str' => MarketplaceMode::from((int) $row->marketplace_mode)->toLegacy(),
                    ]);
                }
            });

        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->dropColumn(['tax_mode', 'marketplace_mode']);
        });

        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->renameColumn('tax_mode_str', 'tax_mode');
            $table->renameColumn('marketplace_mode_str', 'marketplace_mode');
        });
    }
};
