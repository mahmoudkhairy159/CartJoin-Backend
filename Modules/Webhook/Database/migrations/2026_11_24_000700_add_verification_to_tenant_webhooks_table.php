<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_webhooks', function (Blueprint $table): void {
            $table->string('name', 120)->nullable();
            $table->unsignedTinyInteger('verification_required')->default(0);
            $table->unsignedBigInteger('verified_generation')->nullable();
            $table->timestamp('verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenant_webhooks', function (Blueprint $table): void {
            $table->dropColumn(['name', 'verification_required', 'verified_generation', 'verified_at']);
        });
    }
};
