<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->string('family_key', 100)->nullable()->index();
            $table->unsignedInteger('draft_revision')->default(1);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('retired_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->dropIndex(['family_key']);
            $table->dropColumn(['family_key', 'draft_revision', 'published_at', 'retired_at']);
        });
    }
};
