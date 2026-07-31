<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Convert the `updated_by` FK-constrained column (admins.id) to a
     * nullableMorphs polymorphic pair so that both Admin and TenantAdmin
     * can be tracked as the updater without FK violations.
     */
    public function up(): void
    {
        // 1. Drop the FK and the old column.
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropForeign(['updated_by']);
            $table->dropColumn('updated_by');
        });

        // 2. Add the polymorphic pair.
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->nullableMorphs('updated_by');
        });
    }

    /**
     * Reverse: drop the morph pair and restore the original FK column.
     * Data stored in `updated_by_id` / `updated_by_type` will be lost —
     * this is acceptable for a rollback-only scenario.
     */
    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropMorphs('updated_by');
        });

        Schema::table('contact_messages', function (Blueprint $table) {
            $table->foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete();
        });
    }
};
