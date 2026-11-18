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
        Schema::create('notification_topics', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique()->index(); // e.g., "tenant:1", "custom:promotions"
            $table->string('name'); // Human-readable name
            $table->text('description')->nullable();
            $table->string('type')->index(); // tenant, role, user_type, custom, system
            $table->string('identifier')->nullable()->index(); // The ID or value (e.g., tenant ID)
            $table->unsignedTinyInteger('is_system')->default(0)->index(); // System topics are auto-managed
            $table->unsignedTinyInteger('is_active')->default(1)->index();
            $table->json('metadata')->nullable(); // Additional topic data
            $table->timestamps();

            $table->index(['type', 'identifier']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_topics');
    }
};
