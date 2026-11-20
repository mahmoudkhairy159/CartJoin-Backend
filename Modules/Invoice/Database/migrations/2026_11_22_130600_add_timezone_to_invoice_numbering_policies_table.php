<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-2 item 8: the invoice-period timezone rides the policy version, so it
 * can only ever take effect at a period boundary — never mid-period.
 *
 * Legacy rows (and the `invoice_settings` fallback baseline) have a NULL
 * timezone, which the generator reads as UTC — the previous behaviour.
 * New policy versions are stamped with the tenant's `tenant_settings.timezone`
 * at request time and take effect at `effective_on`, together with the
 * reset policy change they belong to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_numbering_policies', function (Blueprint $table): void {
            $table->string('timezone', 64)->nullable()->after('effective_on');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_numbering_policies', function (Blueprint $table): void {
            $table->dropColumn('timezone');
        });
    }
};
