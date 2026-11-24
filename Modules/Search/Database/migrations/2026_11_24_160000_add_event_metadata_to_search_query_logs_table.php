<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('search_query_logs', function (Blueprint $table): void {
            $table->uuid('event_id')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->string('source', 16)->nullable();
            $table->unsignedTinyInteger('click_eligible')->default(0);
            $table->unique(['tenant_id', 'event_id'], 'search_query_logs_tenant_event_unique');
        });
    }

    public function down(): void
    {
        Schema::table('search_query_logs', function (Blueprint $table): void {
            $table->dropUnique('search_query_logs_tenant_event_unique');
            $table->dropColumn(['event_id', 'occurred_at', 'source', 'click_eligible']);
        });
    }
};
