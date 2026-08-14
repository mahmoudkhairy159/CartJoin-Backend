<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BUG-010: `config` was declared as native JSON, but the model mutator
 * stores the bare ciphertext returned by Crypt::encryptString() — which is
 * not a JSON document. MySQL validates JSON columns and rejects it; only
 * SQLite (schemaless TEXT storage) masked the failure. Ciphertext is opaque
 * data, not structured JSON, so it belongs in a TEXT column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_gateways', function (Blueprint $table) {
            $table->text('config')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('payment_gateways', function (Blueprint $table) {
            $table->json('config')->nullable()->change();
        });
    }
};
