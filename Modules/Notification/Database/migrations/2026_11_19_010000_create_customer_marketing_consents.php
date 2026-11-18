<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_marketing_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->tinyInteger('purpose'); // 1 offers, 2 cart recovery
            $table->tinyInteger('channel'); // 1 email, 2 SMS
            $table->tinyInteger('granted')->default(0);
            $table->string('notice_version', 30);
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id', 'purpose', 'channel'], 'customer_marketing_consent_scope');
        });
        Schema::create('customer_marketing_consent_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->tinyInteger('purpose');
            $table->tinyInteger('channel');
            $table->tinyInteger('granted');
            $table->string('notice_version', 30);
            $table->timestamp('created_at');
            $table->index(['tenant_id', 'user_id', 'created_at'], 'customer_consent_events_scope');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_marketing_consent_events');
        Schema::dropIfExists('customer_marketing_consents');
    }
};
