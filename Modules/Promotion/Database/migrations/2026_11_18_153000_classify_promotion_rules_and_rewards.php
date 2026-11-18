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
        foreach ($types as $name => $kind) {
            DB::table($table)->where($prefix.'_type', $name)->update([$column => $kind]);
        }
        DB::table($table)->whereNull($column)->update([$column => 255]);
    }

    public function down(): void
    {
        Schema::table('promotion_rewards', fn (Blueprint $table) => $table->dropColumn('reward_kind'));
        Schema::table('promotion_rules', fn (Blueprint $table) => $table->dropColumn('condition_kind'));
    }
};
