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
        Schema::table('refunds', function (Blueprint $table) {
            $table->timestamp('settled_at')->nullable()->after('status');
            $table->nullableMorphs('settled_by');
            $table->text('failure_reason')->nullable()->after('reason');
        });

        if (in_array(DB::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE refunds MODIFY COLUMN status ENUM('pending','manual_pending','succeeded','failed') NOT NULL DEFAULT 'pending'");
        }
    }

    public function down(): void
    {
        // Normalize rows that would violate the tightened enum before narrowing.
        DB::table('refunds')
            ->where('status', 'manual_pending')
            ->update(['status' => 'pending']);

        if (in_array(DB::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE refunds MODIFY COLUMN status ENUM('pending','succeeded','failed') NOT NULL DEFAULT 'pending'");
        }

        Schema::table('refunds', function (Blueprint $table) {
            $table->dropMorphs('settled_by');
            $table->dropColumn(['settled_at', 'failure_reason']);
        });
    }
};
