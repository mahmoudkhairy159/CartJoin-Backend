<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_groups', fn (Blueprint $table) => $table->timestamp('archived_at')->nullable());
        Schema::table('user_group_members', function (Blueprint $table): void {
            $table->foreignId('tenant_customer_id')->nullable()->constrained('tenant_customers')->nullOnDelete();
        });

        DB::table('user_groups')->select(['id', 'tenant_id'])->chunkById(200, function ($groups): void {
            foreach ($groups as $group) {
                DB::table('user_group_members')->where('user_group_id', $group->id)->update([
                    'tenant_customer_id' => DB::table('tenant_customers')->select('id')->where('tenant_id', $group->tenant_id)
                        ->whereColumn('tenant_customers.user_id', 'user_group_members.user_id'),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('user_group_members', fn (Blueprint $table) => $table->dropConstrainedForeignId('tenant_customer_id'));
        Schema::table('user_groups', fn (Blueprint $table) => $table->dropColumn('archived_at'));
    }
};
