<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['invoices', 'credit_notes'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->unsignedTinyInteger('sequence_series')->nullable()->comment('1=standard, 2=credit_note, 3=proforma');
                $table->char('sequence_period', 6)->nullable();
                $table->unsignedInteger('sequence_ordinal')->nullable();
                $table->unsignedInteger('sequence_policy_version')->nullable();
                $table->index(['tenant_id', 'sequence_series', 'sequence_period', 'sequence_ordinal'], $tableName.'_sequence_metadata_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['invoices', 'credit_notes'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->dropIndex($tableName.'_sequence_metadata_idx');
                $table->dropColumn(['sequence_series', 'sequence_period', 'sequence_ordinal', 'sequence_policy_version']);
            });
        }
    }
};
