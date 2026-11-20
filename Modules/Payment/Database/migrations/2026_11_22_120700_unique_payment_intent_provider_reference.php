<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-1 intent resolution integrity: (provider, provider_intent_id) was a
 * plain index, so two intents could carry the same provider reference and
 * webhook resolution (`resolvePaymentFromNormalizedWebhook`) could bind the
 * event to the wrong intent. The index is now unique; NULL
 * provider_intent_id rows (created before publication) stay allowed — both
 * engines treat NULLs as distinct in a unique index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_intents', function (Blueprint $table): void {
            $table->dropIndex('payment_intents_provider_provider_intent_id_index');
            $table->unique(['provider', 'provider_intent_id'], 'payment_intents_provider_intent_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payment_intents', function (Blueprint $table): void {
            $table->dropUnique('payment_intents_provider_intent_unique');
            $table->index(['provider', 'provider_intent_id']);
        });
    }
};
