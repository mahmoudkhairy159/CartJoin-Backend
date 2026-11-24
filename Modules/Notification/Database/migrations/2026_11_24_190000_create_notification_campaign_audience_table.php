<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_campaign_audience', function (Blueprint $table): void {
            $table->foreignId('campaign_id')->constrained('notification_campaigns')->cascadeOnDelete();
            $table->unsignedBigInteger('recipient_id');
            $table->primary(['campaign_id', 'recipient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_campaign_audience');
    }
};
