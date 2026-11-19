<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->index(['tenant_id', 'id'], 'invoice_audit_source_cursor');
        });
        Schema::table('credit_notes', function (Blueprint $table): void {
            $table->index(['tenant_id', 'id'], 'credit_note_audit_source_cursor');
        });

        Schema::create('invoice_sequence_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->timestamp('audited_at');
            $table->unsignedTinyInteger('numbering_reset');
            $table->unsignedInteger('policy_version');
        });

        Schema::create('invoice_sequence_audit_cohorts', function (Blueprint $table): void {
            $table->id();
            $this->ownership($table);
            $table->string('series', 20);
            $table->char('period', 6);
            $table->unsignedInteger('last_number')->nullable();
            $table->unsignedBigInteger('issued_count')->default(0);
            $table->unsignedBigInteger('exception_count')->default(0);
            $table->unique(['audit_id', 'series', 'period'], 'invoice_audit_cohort_key');
        });

        Schema::create('invoice_sequence_audit_ordinals', function (Blueprint $table): void {
            $table->id();
            $this->ownership($table);
            $table->string('series', 20);
            $table->char('period', 6);
            $table->unsignedInteger('ordinal');
            $this->document($table);
            $table->index(['audit_id', 'series', 'period', 'ordinal', 'id'], 'invoice_audit_ordinal_cursor');
        });

        Schema::create('invoice_sequence_audit_exceptions', function (Blueprint $table): void {
            $table->id();
            $this->ownership($table);
            $table->string('series', 20)->nullable();
            $table->char('period', 6)->nullable();
            $table->unsignedTinyInteger('kind');
            $table->unsignedInteger('ordinal_from')->nullable();
            $table->unsignedInteger('ordinal_to')->nullable();
            $this->document($table);
            $table->index(['tenant_id', 'series', 'period', 'kind'], 'invoice_audit_exception_filters');
            $table->index(['document_type', 'document_id'], 'invoice_audit_document_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_sequence_audit_exceptions');
        Schema::dropIfExists('invoice_sequence_audit_ordinals');
        Schema::dropIfExists('invoice_sequence_audit_cohorts');
        Schema::dropIfExists('invoice_sequence_audits');

        Schema::table('credit_notes', function (Blueprint $table): void {
            $table->dropIndex('credit_note_audit_source_cursor');
        });
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropIndex('invoice_audit_source_cursor');
        });
    }

    private function ownership(Blueprint $table): void
    {
        $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
        $table->foreignId('audit_id')->constrained('invoice_sequence_audits')->cascadeOnDelete();
    }

    private function document(Blueprint $table): void
    {
        $table->unsignedTinyInteger('document_type')->nullable();
        $table->unsignedBigInteger('document_id')->nullable();
        $table->string('document_number', 100)->nullable();
    }
};
