<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_contract_id')->nullable()->index();
            $table->foreign('tenant_contract_id')
                ->references('id')
                ->on('tenant_contracts')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['tenant_contract_id']);
            $table->dropColumn('tenant_contract_id');
        });
    }
};
