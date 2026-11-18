<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_addresses', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('vendor_id');
            $table->foreign('vendor_id')->references('id')->on('vendors')->onDelete('cascade');

            // Optional tenant relationship (legal/warehouse address scoped to one tenant)
            $table->unsignedBigInteger('tenant_id')->nullable();

            // Address type: 1=legal, 2=warehouse, 3=office, 4=returns
            // @see \Modules\Vendor\App\Enums\VendorAddressType
            $table->unsignedTinyInteger('type')->default(3);

            // Soft cross-module references to Area tables — no FK
            $table->unsignedBigInteger('country_id')->nullable();
            $table->unsignedBigInteger('state_id')->nullable();
            $table->unsignedBigInteger('city_id')->nullable();

            $table->string('line1')->nullable();
            $table->string('line2')->nullable();
            $table->string('postal_code')->nullable();

            $table->string('phone')->nullable();

            $table->timestamps();

            $table->index('vendor_id');
            $table->index(['tenant_id', 'vendor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_addresses');
    }
};
