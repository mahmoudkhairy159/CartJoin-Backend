<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-2 item 5: invoices and credit notes are legal retention documents —
 * deleting a tenant must not cascade-delete them (audit finding M9). The
 * tenant FK becomes RESTRICT on both tables; `down()` restores CASCADE.
 *
 * Laravel 12's SQLite grammar rebuilds the table for `dropForeign` /
 * `foreign` alter commands, so this round-trips on the SQLite test database
 * as well as on MySQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropForeign(['tenant_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
        });

        Schema::table('credit_notes', function (Blueprint $table): void {
            $table->dropForeign(['tenant_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('credit_notes', function (Blueprint $table): void {
            $table->dropForeign(['tenant_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropForeign(['tenant_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
        });
    }
};
