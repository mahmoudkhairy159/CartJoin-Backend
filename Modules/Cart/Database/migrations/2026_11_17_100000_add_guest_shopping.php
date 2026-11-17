<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->tinyInteger('is_guest')->default(0)->index();
            // Contact details do not establish account ownership or consume unique identities.
            $table->string('guest_phone', 30)->nullable();
            $table->string('guest_email')->nullable();
        });
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->tinyInteger('guest_checkout_enabled')->default(1);
        });
        Schema::create('guest_shopping_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_shopping_sessions');
        Schema::table('storefront_settings', fn (Blueprint $table) => $table->dropColumn('guest_checkout_enabled'));
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['is_guest']);
            $table->dropColumn(['is_guest', 'guest_phone', 'guest_email']);
        });
    }
};
