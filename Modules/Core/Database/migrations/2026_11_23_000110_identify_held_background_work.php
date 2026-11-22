<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('held_background_work', function (Blueprint $table): void {
            $table->char('work_key', 64)->nullable();
            $table->string('queue_connection', 100)->nullable();
            $table->string('queue_name', 255)->nullable();
            $table->longText('queue_payload')->nullable();
            $table->unique(['tenant_id', 'work_key'], 'held_background_work_tenant_key_unique');
            $table->index(['status', 'held_at', 'id'], 'held_background_work_due_index');
        });
    }

    public function down(): void
    {
        Schema::table('held_background_work', function (Blueprint $table): void {
            $table->dropUnique('held_background_work_tenant_key_unique');
            $table->dropIndex('held_background_work_due_index');
            $table->dropColumn(['work_key', 'queue_connection', 'queue_name', 'queue_payload']);
        });
    }
};
