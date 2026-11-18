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
        Schema::create('notification_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained('notification_topics')->cascadeOnDelete();
            $table->nullableMorphs('subscriber'); // subscriber_id, subscriber_type (User, TenantAdmin, Admin, etc.)
            $table->json('channels')->nullable(); // Preferred channels for this subscription ['database', 'email', 'fcm']
            $table->unsignedTinyInteger('is_active')->default(1)->index();
            $table->timestamp('subscribed_at')->useCurrent();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();

            $table->index(['subscriber_id', 'subscriber_type']);
            $table->unique(['topic_id', 'subscriber_id', 'subscriber_type'], 'unique_subscription');
            $table->index(['is_active', 'topic_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_subscriptions');
    }
};
