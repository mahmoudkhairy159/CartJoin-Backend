<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manual-settlement columns only. Status is unsignedTinyInteger from the
 * create_refunds migration (RefundStatus: 1–4); no MySQL ENUM widening here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->timestamp('settled_at')->nullable()->after('status');
            $table->nullableMorphs('settled_by');
            $table->text('failure_reason')->nullable()->after('reason');
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->dropMorphs('settled_by');
            $table->dropColumn(['settled_at', 'failure_reason']);
        });
    }
};
