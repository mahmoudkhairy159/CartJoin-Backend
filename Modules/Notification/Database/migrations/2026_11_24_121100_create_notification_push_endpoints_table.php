<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_push_endpoints', function (Blueprint $table): void {
            $table->id();
            $table->string('provider_project', 100);
            $table->char('token_hash', 64);
            $table->text('token');
            $table->unsignedTinyInteger('recipient_type');
            $table->unsignedBigInteger('recipient_id');
            $table->unsignedInteger('token_version');
            $table->foreignId('customer_session_id')->nullable()->constrained()->cascadeOnDelete();
            $table->char('staff_session_hash', 64)->nullable();
            $table->string('device_id')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->unique(['provider_project', 'token_hash'], 'notification_push_project_token');
            $table->index(['recipient_type', 'recipient_id', 'device_id'], 'notification_push_recipient_device');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_push_endpoints');
    }
};
