<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-2 item 1: checkout creates the umbrella invoice as a numberless DRAFT;
 * the legal number, the sequence metadata and `issued_at` are all assigned
 * later by `InvoiceService::finalize()` on the first settlement path.
 *
 * `invoice_number` therefore becomes nullable. The UNIQUE (tenant_id,
 * invoice_number) index is intentionally kept: SQLite and MySQL both allow
 * any number of NULLs in a unique index, so unnumbered drafts never collide
 * while numbered documents keep their per-tenant uniqueness guarantee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->string('invoice_number', 100)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->string('invoice_number', 100)->nullable(false)->change();
        });
    }
};
