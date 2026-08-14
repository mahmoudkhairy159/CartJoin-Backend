<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BUG-007 — manual refunds had success (settle) but no withdrawal/failure
 * transition. Adds the missing audit trail columns for that terminal path.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->timestamp('withdrawn_at')->nullable()->after('failure_reason');
            $table->nullableMorphs('withdrawn_by', 'refunds_withdrawn_by_index');
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropMorphs('withdrawn_by', 'refunds_withdrawn_by_index');
            $table->dropColumn('withdrawn_at');
        });
    }
};
