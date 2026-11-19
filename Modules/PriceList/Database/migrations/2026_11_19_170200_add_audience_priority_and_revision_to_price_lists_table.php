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
        $columns = Schema::getColumnListing('price_lists');
        Schema::table('price_lists', function (Blueprint $table) use ($columns): void {
            if (! in_array('audience_type', $columns, true)) {
                $table->unsignedTinyInteger('audience_type')->nullable();
            }
            if (! in_array('legacy_user_group_id', $columns, true)) {
                $table->unsignedBigInteger('legacy_user_group_id')->nullable();
            }
            if (! in_array('legacy_is_active', $columns, true)) {
                $table->unsignedTinyInteger('legacy_is_active')->nullable();
            }
            if (! in_array('priority', $columns, true)) {
                $table->integer('priority')->default(0);
            }
            if (! in_array('revision', $columns, true)) {
                $table->unsignedBigInteger('revision')->default(1);
            }
        });

        $sameTenantGroup = fn ($group) => $group->selectRaw('1')->from('user_groups')
            ->whereColumn('user_groups.id', 'price_lists.user_group_id')
            ->whereColumn('user_groups.tenant_id', 'price_lists.tenant_id');

        // Detach malformed links before making the FK restrictive so they
        // cannot block deletion in another store. Preserve the original group
        // and enabled flag for reconciliation while disabling the live row.
        DB::table('price_lists')->whereNotNull('user_group_id')->whereNotExists($sameTenantGroup)
            ->update([
                'legacy_user_group_id' => DB::raw('user_group_id'),
                'legacy_is_active' => DB::raw('is_active'),
                'user_group_id' => null,
                'audience_type' => null,
                'is_active' => 0,
            ]);

        // Existing private lists remain private. A NULL group can be a public
        // list or a deleted group and requires separate tenant review.
        DB::table('price_lists')->whereNull('audience_type')->whereExists($sameTenantGroup)
            ->update(['audience_type' => 2]);
    }

    public function down(): void
    {
        // Older readers would interpret an unclassified NULL group as public.
        DB::table('price_lists')->whereNull('audience_type')->whereNull('user_group_id')->update(['is_active' => 0]);

        Schema::table('price_lists', function (Blueprint $table): void {
            $table->dropColumn(['audience_type', 'legacy_user_group_id', 'legacy_is_active', 'priority', 'revision']);
        });
    }
};
