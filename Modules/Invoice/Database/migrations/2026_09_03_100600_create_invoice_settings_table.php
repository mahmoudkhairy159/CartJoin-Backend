<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedTinyInteger('is_enabled')->default(1);
            // InvoiceNumberingReset int-backed enum: never=1, yearly=2, monthly=3
            $table->unsignedTinyInteger('numbering_reset')->default(3);
            $table->unsignedSmallInteger('due_days')->nullable();
            $table->string('legal_name')->nullable();
            $table->string('tax_registration_number')->nullable();
            $table->json('billing_address')->nullable();
            $table->text('footer_terms')->nullable();
            $table->string('logo_path')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unique('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_settings');
    }
};
