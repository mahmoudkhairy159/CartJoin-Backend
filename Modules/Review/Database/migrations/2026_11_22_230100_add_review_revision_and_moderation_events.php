<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table): void {
            $table->unsignedInteger('revision')->default(1);
        });
        Schema::table('review_images', function (Blueprint $table): void {
            $table->unsignedTinyInteger('media_status')->nullable();
        });
        Schema::create('review_moderation_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            // Keep the decision history after the buyer removes the review.
            $table->unsignedBigInteger('review_id');
            $table->unsignedInteger('revision');
            $table->unsignedTinyInteger('action');
            $table->unsignedTinyInteger('previous_status')->nullable();
            $table->unsignedTinyInteger('status')->nullable();
            $table->nullableMorphs('actor');
            $table->string('reason', 1000)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'review_id', 'revision'], 'review_history_revision_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_moderation_events');
        Schema::table('review_images', fn (Blueprint $table) => $table->dropColumn('media_status'));
        Schema::table('reviews', fn (Blueprint $table) => $table->dropColumn('revision'));
    }
};
