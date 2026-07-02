<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taxes', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            /* =========================
             * Tax Identity
             * ========================= */
            $table->string('code', 50)
                ->unique()
                ->comment('Tax code (e.g., VAT, GST, SALES_US)');

            /* =========================
             * Tax Value
             * ========================= */
            $table->decimal('rate', 8, 4)
                ->comment('Tax rate as percentage (e.g., 15.0000)');

            /* =========================
             * Geography
             * ========================= */
            $table->foreignId('country_id')
                ->nullable()
                ->constrained('countries')
                ->cascadeOnDelete();
            /* =========================
             * Status
             * ========================= */
            $table->unsignedTinyInteger('is_active')
                ->default(1)
                ->comment('0=Inactive, 1=Active');

            $table->timestamps();
            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');


            $table->index('tenant_id');
            $table->index(['tenant_id', 'code']);
            $table->index(['tenant_id', 'country_id']);
            $table->index(['tenant_id', 'is_active']);
            $table->index(['tenant_id', 'country_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('taxes');
    }
};
