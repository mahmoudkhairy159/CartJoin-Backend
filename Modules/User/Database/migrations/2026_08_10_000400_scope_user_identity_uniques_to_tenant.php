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
            $table->dropUnique('users_username_unique');
            $table->dropUnique('users_email_unique');
            $table->dropUnique('users_phone_unique');
            $table->dropUnique('users_normalized_phone_unique');

            $table->unique(['tenant_id', 'username'], 'users_tenant_username_unique');
            $table->unique(['tenant_id', 'email'], 'users_tenant_email_unique');
            $table->unique(['tenant_id', 'phone'], 'users_tenant_phone_unique');
            $table->unique(['tenant_id', 'normalized_phone'], 'users_tenant_normalized_phone_unique');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_tenant_username_unique');
            $table->dropUnique('users_tenant_email_unique');
            $table->dropUnique('users_tenant_phone_unique');
            $table->dropUnique('users_tenant_normalized_phone_unique');

            $table->unique('username', 'users_username_unique');
            $table->unique('email', 'users_email_unique');
            $table->unique('phone', 'users_phone_unique');
            $table->unique('normalized_phone', 'users_normalized_phone_unique');
        });
    }
};
