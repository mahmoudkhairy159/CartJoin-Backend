<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_capacity_packs', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 64);
            $table->unsignedInteger('version');
            $table->string('resource', 16);
            $table->unsignedInteger('units');
            $table->unsignedTinyInteger('billing_cycle');
            $table->char('currency_code', 3);
            $table->decimal('price', 10, 2);
            $table->unsignedTinyInteger('is_published')->default(0);
            $table->timestamps();
            $table->unique(['slug', 'version']);
        });
        Schema::table('tenant_subscriptions', function (Blueprint $table): void {
            $table->json('capacity_packs')->nullable();
            $table->json('pending_capacity_packs')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenant_subscriptions', fn (Blueprint $table) => $table->dropColumn(['capacity_packs', 'pending_capacity_packs']));
        Schema::dropIfExists('subscription_capacity_packs');
    }
};
