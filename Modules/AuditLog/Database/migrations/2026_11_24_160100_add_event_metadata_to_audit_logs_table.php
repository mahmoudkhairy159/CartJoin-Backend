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
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->uuid('event_id')->nullable()->unique();
            $table->timestamp('occurred_at')->nullable();
            $table->unsignedBigInteger('original_tenant_id')->nullable();
        });

        DB::table('audit_logs')->whereNotNull('tenant_id')->update(['original_tenant_id' => DB::raw('tenant_id')]);
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropUnique(['event_id']);
            $table->dropColumn(['event_id', 'occurred_at', 'original_tenant_id']);
        });
    }
};
