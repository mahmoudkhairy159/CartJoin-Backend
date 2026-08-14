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
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('working_hour_slots', function (Blueprint $table) {
            $table->dropForeign(['working_hour_id']);
            $table->foreign('working_hour_id', 'whs_working_hour_fk')
                ->references('id')
                ->on('working_hours')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('working_hour_slots', function (Blueprint $table) {
            $table->dropForeign('whs_working_hour_fk');
            $table->foreign('working_hour_id')
                ->references('id')
                ->on('working_hours');
        });
    }
};
