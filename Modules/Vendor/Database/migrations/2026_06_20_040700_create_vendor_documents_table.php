<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Vendor\App\Enums\VendorDocumentStatus;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vendor_id');
            // Type: 1=trade_license, 2=tax_certificate, 3=bank_statement,
            // 4=identity_document, 5=other
            // @see \Modules\Vendor\App\Enums\VendorDocumentType
            $table->unsignedTinyInteger('type');
            $table->string('path');
            // Status: 1=pending, 2=approved, 3=rejected
            // @see \Modules\Vendor\App\Enums\VendorDocumentStatus
            $table->unsignedTinyInteger('status')->default(VendorDocumentStatus::PENDING->value);
            $table->timestamps();

            $table->index('vendor_id');

            $table->foreign('vendor_id')->references('id')->on('vendors')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_documents');
    }
};
