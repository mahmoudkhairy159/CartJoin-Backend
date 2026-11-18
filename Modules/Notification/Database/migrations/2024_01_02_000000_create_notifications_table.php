<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('system_notifications', function (Blueprint $table) {
            $table->id();
            // Never chain ->index() after ->constrained(); it names the FK "1" and fails on MySQL.
            $table->foreignId('topic_id')->nullable()->constrained('notification_topics')->nullOnDelete();
            $table->nullableMorphs('user');
            $table->string('type')->default('custom')->index();
            $table->string('target')->nullable()->index();
            $table->string('channel')->default('database')->index();
            $table->json('data')->nullable();
            $table->string('status')->default('pending')->index();
            $table->unsignedTinyInteger('is_broadcast')->default(0)->index();
            $table->integer('recipients_count')->default(0)->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable()->index();
            $table->timestamps();

            $table->index(['user_id', 'user_type']);
            $table->index(['status', 'channel']);
            $table->index(['is_broadcast', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_notifications');
    }
};
