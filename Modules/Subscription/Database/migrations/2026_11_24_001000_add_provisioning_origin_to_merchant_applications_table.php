<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchant_applications', function (Blueprint $table): void {
            $table->unsignedTinyInteger('source')->default(1)->comment('1=public application, 2=platform provisioning');
            $table->char('provisioning_fingerprint', 64)->nullable();
            $table->index(['source', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('merchant_applications', function (Blueprint $table): void {
            $table->dropIndex(['source', 'status', 'id']);
            $table->dropColumn(['source', 'provisioning_fingerprint']);
        });
    }
};
