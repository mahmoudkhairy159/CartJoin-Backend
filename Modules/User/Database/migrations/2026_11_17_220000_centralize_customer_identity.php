<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\User\App\Contracts\CustomerIdentityAuditServiceInterface;

return new class extends Migration
{
    public function up(): void
    {
        // Fail BEFORE changing schema if legacy identities need ownership review.
        $audit = app(CustomerIdentityAuditServiceInterface::class)->audit();
        if (! $audit['identity_data_ready']) {
            throw new RuntimeException('Resolve customer identity preflight blockers before centralizing accounts; no accounts are automatically merged.');
        }
        Schema::table('tenant_customers', function (Blueprint $table): void {
            $table->unsignedBigInteger('default_shipping_address_id')->nullable();
            $table->unsignedBigInteger('default_billing_address_id')->nullable();
        });
        DB::table('users')->whereNotNull('tenant_id')->where('is_guest', 0)->orderBy('id')->chunkById(500, function ($users): void {
            foreach ($users as $user) {
                DB::table('tenant_customers')->insertOrIgnore([
                    'tenant_id' => $user->tenant_id, 'user_id' => $user->id,
                    'is_active' => 1, 'blocked' => 0,
                    'default_shipping_address_id' => $user->default_shipping_address_id,
                    'default_billing_address_id' => $user->default_billing_address_id,
                    'created_at' => $user->created_at, 'updated_at' => $user->updated_at,
                ]);
                DB::table('tenant_customers')->where('tenant_id', $user->tenant_id)->where('user_id', $user->id)->update([
                    'default_shipping_address_id' => $user->default_shipping_address_id,
                    'default_billing_address_id' => $user->default_billing_address_id,
                ]);
            }
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['tenant_id']);
            foreach (['username', 'email', 'phone', 'normalized_phone'] as $field) {
                $table->dropUnique('users_tenant_'.$field.'_unique');
            }
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('tenant_id')->nullable()->change();
            $table->foreign('tenant_id')->references('id')->on('tenants')->nullOnDelete();
            foreach (['username', 'email', 'phone', 'normalized_phone'] as $field) {
                $table->unique($field, 'users_global_'.$field.'_unique');
            }
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNull('tenant_id')->exists()
            || DB::table('tenant_customers')->join('users', 'users.id', '=', 'tenant_customers.user_id')
                ->whereColumn('users.tenant_id', '<>', 'tenant_customers.tenant_id')->exists()) {
            throw new RuntimeException('Central customers or cross-store relationships exist; reverting to tenant-owned identity requires an explicit data migration.');
        }
        DB::table('tenant_customers')->orderBy('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('users')->where('id', $row->user_id)->where('tenant_id', $row->tenant_id)->update([
                    'default_shipping_address_id' => $row->default_shipping_address_id,
                    'default_billing_address_id' => $row->default_billing_address_id,
                ]);
            }
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['tenant_id']);
            foreach (['username', 'email', 'phone', 'normalized_phone'] as $field) {
                $table->dropUnique('users_global_'.$field.'_unique');
            }
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('tenant_id')->nullable(false)->change();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            foreach (['username', 'email', 'phone', 'normalized_phone'] as $field) {
                $table->unique(['tenant_id', $field], 'users_tenant_'.$field.'_unique');
            }
        });
        Schema::table('tenant_customers', fn (Blueprint $table) => $table->dropColumn(['default_shipping_address_id', 'default_billing_address_id']));
    }
};
