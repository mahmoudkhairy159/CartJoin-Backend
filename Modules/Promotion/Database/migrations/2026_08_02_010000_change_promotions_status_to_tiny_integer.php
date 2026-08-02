<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Converts the promotions.status column from its original MySQL native ENUM
 * to an unsignedTinyInteger backed by the
 * Modules\Promotion\App\Enums\PromotionStatus enum, and backfills any
 * existing rows using the legacy string values.
 *
 * Legacy value map (original migration):
 *   'draft'     => 1 (PromotionStatus::DRAFT)
 *   'active'    => 2 (PromotionStatus::ACTIVE)
 *   'ended'     => 3 (PromotionStatus::ENDED)
 *   'cancelled' => 4 (PromotionStatus::CANCELLED)
 *
 * The original create_promotions_table migration has also been updated to
 * define `status` as unsignedTinyInteger directly, so on fresh installs this
 * migration is a no-op (guarded by statusIsNumeric()).
 */
return new class extends Migration
{
    public function up(): void
    {
        // On fresh installs the create migration already defines `status` as
        // an unsignedTinyInteger, so there is nothing to convert or backfill.
        // Comparing an integer column against the legacy string values would
        // otherwise raise "1292 Truncated incorrect DOUBLE value" under strict mode.
        if ($this->statusIsNumeric()) {
            return;
        }

        // Backfill existing rows from their legacy string values to the int enum.
        // Done before changing column type so the cast is valid for all rows.
        DB::table('promotions')->where('status', 'draft')->update(['status' => 1]);
        DB::table('promotions')->where('status', 'active')->update(['status' => 2]);
        DB::table('promotions')->where('status', 'ended')->update(['status' => 3]);
        DB::table('promotions')->where('status', 'cancelled')->update(['status' => 4]);

        Schema::table('promotions', function (Blueprint $table) {
            // 1=draft, 2=active, 3=ended, 4=cancelled — backed by PromotionStatus enum
            $table->unsignedTinyInteger('status')->default(1)->change();
        });
    }

    private function statusIsNumeric(): bool
    {
        foreach (Schema::getColumns('promotions') as $column) {
            if ($column['name'] === 'status') {
                return str_contains(strtolower((string) $column['type_name']), 'int');
            }
        }

        return false;
    }

    public function down(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->enum('status', ['draft', 'active', 'ended', 'cancelled'])
                ->default('draft')
                ->change();
        });

        DB::table('promotions')->where('status', 1)->update(['status' => 'draft']);
        DB::table('promotions')->where('status', 2)->update(['status' => 'active']);
        DB::table('promotions')->where('status', 3)->update(['status' => 'ended']);
        DB::table('promotions')->where('status', 4)->update(['status' => 'cancelled']);
    }
};
