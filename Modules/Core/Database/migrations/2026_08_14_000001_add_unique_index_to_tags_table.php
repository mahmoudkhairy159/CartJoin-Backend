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
        $duplicateIds = DB::table('tags')
            ->select('id')
            ->whereIn('name', function ($query) {
                $query->select('name')
                    ->from('tags')
                    ->groupBy('name')
                    ->havingRaw('COUNT(*) > 1');
            })
            ->whereNotIn('id', function ($query) {
                $query->selectRaw('MIN(id)')
                    ->from('tags')
                    ->groupBy('name');
            })
            ->pluck('id');

        if ($duplicateIds->isNotEmpty()) {
            DB::table('tags')->whereIn('id', $duplicateIds)->delete();
        }

        Schema::table('tags', function (Blueprint $table) {
            $table->unique('name', 'tags_name_uq');
        });
    }

    public function down(): void
    {
        Schema::table('tags', function (Blueprint $table) {
            $table->dropUnique('tags_name_uq');
        });
    }
};
