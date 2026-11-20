<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->uuid('creation_key')->nullable();
            $table->string('creation_fingerprint', 64)->nullable();
            $table->unique(['tenant_id', 'order_id', 'creation_key'], 'shipment_creation_identity');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->dropUnique('shipment_creation_identity');
            $table->dropColumn(['creation_key', 'creation_fingerprint']);
        });
    }
};
