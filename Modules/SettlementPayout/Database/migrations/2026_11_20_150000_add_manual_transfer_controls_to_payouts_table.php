<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payouts', function (Blueprint $table): void {
            $table->uuid('destination_verification_version')->nullable();
            $table->string('destination_fingerprint', 64)->nullable();
            $table->unsignedInteger('transfer_cycle')->default(0);
            $table->unsignedBigInteger('processing_actor_id')->nullable();
            $table->string('processing_bank_fingerprint', 64)->nullable();
            $table->unsignedBigInteger('evidence_verified_by_id')->nullable();
            $table->unsignedTinyInteger('hold_origin')->nullable()->comment('1=tenant, 2=platform');
            $table->unsignedTinyInteger('evidence_outcome')->nullable()->comment('1=paid, 2=not executed');
            $table->dateTime('evidence_verified_at')->nullable();
        });

        Schema::create('payout_transfer_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('payout_id')->constrained('payouts')->cascadeOnDelete();
            $table->unsignedInteger('transfer_cycle');
            $table->unsignedTinyInteger('outcome')->comment('1=paid, 2=not executed');
            $table->text('evidence_reference');
            $table->string('evidence_identity', 64)->unique('payout_evidence_artifact_unique');
            $table->string('bank_account_fingerprint', 64);
            $table->string('transfer_identity', 64)->nullable()->unique('payout_evidence_transfer_unique');
            $table->string('transfer_reference', 128)->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->string('destination_fingerprint', 64)->nullable();
            $table->dateTime('transferred_at')->nullable();
            $table->unsignedBigInteger('verified_by_id');
            $table->string('verified_by_type');
            $table->dateTime('verified_at');
            $table->unique(['tenant_id', 'payout_id', 'transfer_cycle'], 'payout_evidence_cycle_unique');
        });

        DB::table('payouts')->where(function ($query): void {
            $query->whereNotNull('processing_at')->orWhereIn('status', [2, 5])
                ->orWhereExists(fn ($event) => $event->selectRaw('1')->from('payout_events')
                    ->whereColumn('payout_events.tenant_id', 'payouts.tenant_id')
                    ->whereColumn('payout_events.payout_id', 'payouts.id')->where('payout_events.event_type', 2));
        })->update(['transfer_cycle' => 1]);

        DB::table('payouts')->select('id', 'tenant_id')->addSelect([
            'processing_event_payload' => DB::table('payout_events')->select('payload')
                ->whereColumn('payout_events.tenant_id', 'payouts.tenant_id')
                ->whereColumn('payout_events.payout_id', 'payouts.id')
                ->where('payout_events.event_type', 2)->orderByDesc('payout_events.id')->limit(1),
        ])->where('transfer_cycle', 1)->whereIn('status', [1, 2, 3, 5, 6])
            ->chunkById(200, function ($payouts): void {
                foreach ($payouts as $payout) {
                    $payload = json_decode((string) $payout->processing_event_payload, true);
                    $actor = filter_var($payload['actor_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($actor !== false) {
                        DB::table('payouts')->where('id', $payout->id)->where('tenant_id', $payout->tenant_id)
                            ->update(['processing_actor_id' => $actor]);
                    }
                }
            });
    }

    public function down(): void
    {
        if (DB::table('payouts')->where('status', 7)->exists() || DB::table('payout_transfer_evidence')->exists()) {
            throw new \RuntimeException('Resolve unknown payouts and retain reviewed evidence before rolling back manual transfer controls.');
        }

        Schema::dropIfExists('payout_transfer_evidence');
        Schema::table('payouts', function (Blueprint $table): void {
            $table->dropColumn(['destination_verification_version', 'destination_fingerprint', 'transfer_cycle',
                'processing_actor_id', 'processing_bank_fingerprint', 'evidence_verified_by_id', 'hold_origin', 'evidence_outcome', 'evidence_verified_at']);
        });
    }
};
