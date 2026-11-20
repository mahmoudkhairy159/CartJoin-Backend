<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_shipments', function (Blueprint $table): void {
            $table->uuid('attachment_key')->nullable();
            $table->string('attachment_fingerprint', 64)->nullable();
            $table->unique(['return_request_id', 'attachment_key'], 'return_shipment_attachment_identity');
        });
    }

    public function down(): void
    {
        Schema::table('return_shipments', function (Blueprint $table): void {
            $table->dropUnique('return_shipment_attachment_identity');
            $table->dropColumn(['attachment_key', 'attachment_fingerprint']);
        });
    }
};
