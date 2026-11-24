<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_ticket_reads', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->string('viewer_type', 100);
            $table->unsignedBigInteger('viewer_id');
            $table->unsignedBigInteger('last_message_id');
            $table->primary(['ticket_id', 'viewer_type', 'viewer_id'], 'support_ticket_reads_viewer');
        });

        Schema::table('support_ticket_messages', function (Blueprint $table) {
            $table->index(['ticket_id', 'id'], 'support_ticket_messages_ticket_cursor');
        });
    }

    public function down(): void
    {
        Schema::table('support_ticket_messages', function (Blueprint $table) {
            $table->dropIndex('support_ticket_messages_ticket_cursor');
        });

        Schema::dropIfExists('support_ticket_reads');
    }
};
