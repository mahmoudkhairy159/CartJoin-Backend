<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('carts', function (Blueprint $table): void {
            // Old writers may still insert a cart during the expand phase.
            $table->uuid('purchase_cycle')->nullable()->unique();
            $table->unsignedBigInteger('basket_version')->default(1);
        });
        DB::table('carts')->whereNull('purchase_cycle')->select('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('carts')->where('id', $row->id)->whereNull('purchase_cycle')
                    ->update(['purchase_cycle' => (string) Str::uuid()]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('carts', function (Blueprint $table): void {
            $table->dropUnique(['purchase_cycle']);
            $table->dropColumn(['purchase_cycle', 'basket_version']);
        });
    }
};
