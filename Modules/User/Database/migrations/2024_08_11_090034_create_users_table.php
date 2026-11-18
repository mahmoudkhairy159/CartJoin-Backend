<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\User\App\Enums\PreferredLanguageEnum;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();

            // Identity
            $table->string('name')->nullable();
            $table->string('username');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('normalized_phone', 14)->nullable();
            $table->string('pending_phone')->nullable();
            $table->timestamp('pending_phone_requested_at')->nullable();
            $table->string('password')->nullable();

            // Status
            $table->tinyInteger('is_active')->default(1);
            $table->tinyInteger('blocked')->default(0);
            $table->tinyInteger('must_change_password')->default(0);

            // Profile
            $table->string('image')->nullable();

            // Preferences
            // DATA-002 — project-standard integer-backed enum, never a
            // database-native enum. The persisted value maps to a locale
            // code via PreferredLanguageCast on the model.
            $table->unsignedTinyInteger('preferable_language')->default(PreferredLanguageEnum::default()->value);
            $table->unsignedTinyInteger('dark_mode')->default(0);
            $table->string('registered_from', 50)->nullable();

            // Security / Login tracking
            $table->unsignedInteger('login_attempts')->default(0);
            $table->unsignedInteger('token_version')->default(1);
            $table->timestamp('last_failed_login_at')->nullable();
            $table->timestamp('last_login_at')->nullable();

            // Lifecycle
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->timestamp('deleted_by_user_at')->nullable();

            // Tenant
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();

            // Default addresses
            // Soft references (no FK constraint) to user_addresses.id, matching the
            // existing soft-ref convention used for city_id/state_id/country_id. A
            // constrained FK would create a circular dependency because the users
            // table is created before user_addresses. Uniqueness of the default per
            // user is structural: a single column can only point at one address.
            $table->unsignedBigInteger('default_shipping_address_id')->nullable();
            $table->unsignedBigInteger('default_billing_address_id')->nullable();

            $table->timestamps();
            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');

            // Indexes
            $table->index('email');
            $table->index('username');
            $table->index('is_active');
            $table->index('tenant_id');
            $table->index(['is_active', 'tenant_id']);
            $table->index('must_change_password');
            $table->index('login_attempts');
            $table->index('last_failed_login_at');
            $table->index('deleted_by_user_at');
            $table->index(['created_by_id', 'created_by_type']);
            $table->index(['updated_by_id', 'updated_by_type']);
            $table->index('default_shipping_address_id');
            $table->index('default_billing_address_id');

            $table->unique(['tenant_id', 'username'], 'users_tenant_username_unique');
            $table->unique(['tenant_id', 'email'], 'users_tenant_email_unique');
            $table->unique(['tenant_id', 'phone'], 'users_tenant_phone_unique');
            $table->unique(['tenant_id', 'normalized_phone'], 'users_tenant_normalized_phone_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
