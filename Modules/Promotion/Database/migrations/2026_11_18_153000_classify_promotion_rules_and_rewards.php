<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->classify('promotion_rules', 'condition', [
            'product' => 1, 'cart_total_above' => 2, 'category_in' => 3,
        ]);
        $this->classify('promotion_rewards', 'reward', [
            'percentage' => 1, 'percentage_off' => 1, 'fixed' => 2, 'fixed_off' => 2,
            'fixed_amount_off' => 2, 'free_shipping' => 3,
        ]);
    }

    private function classify(string $table, string $prefix, array $types): void
    {
        $column = $prefix.'_kind';
        Schema::table($table, function (Blueprint $blueprint) use ($column): void {
            $blueprint->unsignedTinyInteger($column)->nullable();
        });
        $typeColumn = $prefix.'_type';
        DB::table($table)->select(['id', $typeColumn])->chunkById(500, function ($rows) use ($table, $column, $typeColumn, $types): void {
            // Classify exact wire spellings consistently across database collations.
            $groups = [];
            foreach ($rows as $row) {
                $kind = $types[$row->{$typeColumn}] ?? 255;
                $groups[$kind][] = $row->id;
            }
            foreach ($groups as $kind => $ids) {
                DB::table($table)->whereIn('id', $ids)->update([$column => $kind]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('promotion_rewards', fn (Blueprint $table) => $table->dropColumn('reward_kind'));
        Schema::table('promotion_rules', fn (Blueprint $table) => $table->dropColumn('condition_kind'));
    }
};
