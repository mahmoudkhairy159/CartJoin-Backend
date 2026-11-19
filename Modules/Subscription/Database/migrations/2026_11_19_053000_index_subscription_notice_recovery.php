<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_notices', function (Blueprint $table): void {
            $table->index(['sent_at', 'updated_at', 'id'], 'subscription_notices_recovery_index');
        });
    }

    public function down(): void
    {
        Schema::table('subscription_notices', function (Blueprint $table): void {
            $table->dropIndex('subscription_notices_recovery_index');
        });
    }
};
