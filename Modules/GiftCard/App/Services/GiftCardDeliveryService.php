<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardDeliveryInterface;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardDeliveryStatus;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Jobs\DeliverGiftCardJob;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardDelivery;
use Modules\GiftCard\App\Notifications\GiftCardDeliveryNotification;
use Throwable;

final class GiftCardDeliveryService implements GiftCardDeliveryInterface
{
    private const BACKOFF_SECONDS = [60, 300, 900, 3600];

    public function __construct(
        private readonly GiftCardCodeService $codes,
        private readonly GiftCardRepositoryInterface $cards,
        private readonly AuditLogServiceInterface $audit,
    ) {}

    public function assertTransport(): string
    {
        $mailer = (string) config('giftcard.delivery_mailer');
        $transport = config("mail.mailers.{$mailer}.transport");
        if (! in_array($transport, ['smtp', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun'], true)) {
            throw ValidationException::withMessages(['delivery' => __('giftcard::delivery.unavailable')]);
        }

        return $mailer;
    }

    /** Caller holds the card lock or is creating the card in the same transaction. */
    public function stage(GiftCard $card, string $rawCode, ?Carbon $availableAt): GiftCardDelivery
    {
        $generation = (int) $this->deliveries((int) $card->tenant_id, (int) $card->id)->max('generation') + 1;
        $delivery = GiftCardDelivery::query()->create([
            'tenant_id' => $card->tenant_id,
            'gift_card_id' => $card->id,
            'public_id' => (string) Str::uuid(),
            'generation' => $generation,
            'status' => GiftCardDeliveryStatus::QUEUED,
            'delivery_secret' => $rawCode,
            'available_at' => $availableAt,
        ]);
        if ($availableAt !== null && ! $availableAt->isFuture()) {
            DeliverGiftCardJob::dispatch((int) $card->tenant_id, (string) $delivery->public_id)->afterCommit();
        }

        return $delivery;
    }

    public function release(GiftCard $card, Carbon $availableAt): void
    {
        $delivery = $this->deliveries((int) $card->tenant_id, (int) $card->id)->latest('generation')->lockForUpdate()->first();
        if ($delivery === null || $delivery->status !== GiftCardDeliveryStatus::QUEUED || $delivery->available_at !== null) {
            return;
        }
        $delivery->update(['available_at' => $availableAt]);
        if (! $availableAt->isFuture()) {
            DeliverGiftCardJob::dispatch((int) $card->tenant_id, (string) $delivery->public_id)->afterCommit();
        }
    }

    public function cancelPending(GiftCard $card): void
    {
        $this->deliveries((int) $card->tenant_id, (int) $card->id)
            ->whereIn('status', [GiftCardDeliveryStatus::QUEUED->value, GiftCardDeliveryStatus::SENDING->value])
            ->update([
                'status' => GiftCardDeliveryStatus::CANCELLED->value, 'delivery_secret' => null,
                'available_at' => null, 'lease_token' => null, 'lease_until' => null,
            ]);
    }

    public function history(int $tenantId, string $publicId): array
    {
        $card = $this->cards->findByPublicId($tenantId, $publicId) ?? abort(404);

        return $this->deliveries($tenantId, (int) $card->id)->latest('generation')->limit(30)
            ->get()->map(fn (GiftCardDelivery $delivery) => $this->describe($delivery))->all();
    }

    public function reissue(int $tenantId, string $publicId, int $actorId, string $reason): array
    {
        $this->assertTransport();

        return DB::transaction(function () use ($tenantId, $publicId, $actorId, $reason): array {
            $card = $this->cards->findByPublicId($tenantId, $publicId, true) ?? abort(404);
            abort_if($card->lifecycle_status !== GiftCardStatus::ACTIVE || $card->expires_at?->isPast()
                || $card->owner_user_id !== null || blank($card->recipient_email)
                || $card->reservations()->where('status', GiftCardReservationStatus::ACTIVE->value)->exists(),
                409, __('giftcard::delivery.reissue_conflict'));

            $previous = $this->deliveries($tenantId, (int) $card->id)->latest('generation')->lockForUpdate()->first();
            abort_if($previous?->status === GiftCardDeliveryStatus::SENDING && $previous->lease_until?->isFuture(),
                409, __('giftcard::delivery.reissue_conflict'));

            if ($previous !== null && in_array($previous->status, [GiftCardDeliveryStatus::QUEUED, GiftCardDeliveryStatus::SENDING], true)) {
                $previous->update([
                    'status' => GiftCardDeliveryStatus::CANCELLED, 'delivery_secret' => null,
                    'lease_token' => null, 'lease_until' => null,
                ]);
            }

            $raw = $this->codes->generate();
            $card->forceFill($this->codes->identity($tenantId, $raw) + ['code' => null, 'delivered_at' => null])->save();
            DB::afterCommit(fn () => Cache::forget('gift-card-delivery:'.$card->public_id));

            $actor = auth('tenant-api')->user();
            $this->audit->record('gift-card.delivery-reissued', $card, [
                'tenant_id' => $tenantId, 'public_id' => $publicId, 'actor_id' => $actorId,
                'reason' => GiftCardService::safeReason($reason),
            ], $actor);

            return $this->describe($this->stage($card, $raw, now()));
        }, 3);
    }

    public function queueDue(int $tenantId): void
    {
        GiftCardDelivery::query()->where('tenant_id', $tenantId)
            ->where(function ($query): void {
                $query->where(fn ($queued) => $queued->where('status', GiftCardDeliveryStatus::QUEUED->value)->where('available_at', '<=', now()))
                    ->orWhere(fn ($sending) => $sending->where('status', GiftCardDeliveryStatus::SENDING->value)->where('lease_until', '<=', now()));
            })->select(['id', 'public_id'])->chunkById(100, function ($batch) use ($tenantId): void {
                foreach ($batch as $delivery) {
                    DeliverGiftCardJob::dispatch($tenantId, (string) $delivery->public_id);
                }
            });
    }

    public function send(int $tenantId, string $publicId): void
    {
        $candidate = GiftCardDelivery::query()->where('tenant_id', $tenantId)->where('public_id', $publicId)
            ->first(['id', 'gift_card_id']);
        if ($candidate === null) {
            return;
        }
        $lease = (string) Str::uuid();
        $claimed = DB::transaction(function () use ($tenantId, $candidate, $lease): ?array {
            $card = $this->cards->queryForTenant($tenantId)->whereKey($candidate->gift_card_id)->lockForUpdate()->firstOrFail();
            $delivery = $this->deliveries($tenantId, (int) $card->id)->whereKey($candidate->id)->lockForUpdate()->firstOrFail();
            $queued = $delivery->status === GiftCardDeliveryStatus::QUEUED
                && $delivery->available_at !== null && ! $delivery->available_at->isFuture();
            $stuck = $delivery->status === GiftCardDeliveryStatus::SENDING && $delivery->lease_until?->isPast();
            if ($stuck) {
                // The previous transport call may have succeeded before the worker died.
                $delivery->update([
                    'status' => GiftCardDeliveryStatus::FAILED,
                    'available_at' => null,
                    'lease_until' => null,
                    'lease_token' => null,
                    'delivery_secret' => null,
                    'failure_code' => 'provider-outcome-unknown',
                ]);

                return null;
            }
            if (! $queued) {
                return null;
            }
            if ($card->legacy_quarantined_at || $card->owner_user_id !== null || $card->expires_at?->isPast()
                || in_array($card->lifecycle_status, [GiftCardStatus::CANCELLED, GiftCardStatus::EXPIRED], true)) {
                $delivery->update(['status' => GiftCardDeliveryStatus::CANCELLED, 'delivery_secret' => null]);

                return null;
            }
            if ($card->lifecycle_status === GiftCardStatus::SUSPENDED) {
                $delivery->update(['status' => GiftCardDeliveryStatus::QUEUED, 'available_at' => now()->addHour()]);

                return null;
            }
            if (! in_array($card->lifecycle_status, [GiftCardStatus::ACTIVE, GiftCardStatus::DEPLETED], true)) {
                return null;
            }
            if ($delivery->attempts > count(self::BACKOFF_SECONDS)) {
                $delivery->update(['status' => GiftCardDeliveryStatus::FAILED, 'delivery_secret' => null, 'failure_code' => 'delivery-attempts-exhausted']);

                return null;
            }
            $delivery->update([
                'status' => GiftCardDeliveryStatus::SENDING, 'attempts' => $delivery->attempts + 1,
                'lease_until' => now()->addMinutes(3), 'lease_token' => $lease,
            ]);

            return [$card, $delivery];
        }, 3);
        if ($claimed === null) {
            return;
        }
        [$card, $delivery] = $claimed;
        $sent = false;
        $outcomeUnknown = false;
        try {
            $mailer = $this->assertTransport();
            $secret = $delivery->delivery_secret;
            if (is_string($secret) && filled($card->recipient_email)) {
                $sent = (new GiftCardDeliveryNotification)->send(
                    $mailer, $card->recipient_email, $secret, (string) $card->initial_balance.' '.$card->currency?->code,
                    $card->gift_message, (string) $delivery->public_id,
                );
            }
        } catch (Throwable) {
            $outcomeUnknown = true;
        }

        DB::transaction(function () use ($tenantId, $card, $delivery, $lease, $sent, $outcomeUnknown): void {
            $locked = $this->cards->queryForTenant($tenantId)->whereKey($card->id)->lockForUpdate()->firstOrFail();
            $current = $this->deliveries($tenantId, (int) $locked->id)->whereKey($delivery->id)
                ->where('lease_token', $lease)->lockForUpdate()->first();
            if ($current === null) {
                return;
            }
            $delay = $outcomeUnknown ? null : (self::BACKOFF_SECONDS[$current->attempts - 1] ?? null);
            $status = $sent ? GiftCardDeliveryStatus::SENT : ($delay === null ? GiftCardDeliveryStatus::FAILED : GiftCardDeliveryStatus::QUEUED);
            $current->update([
                'status' => $status, 'available_at' => $status === GiftCardDeliveryStatus::QUEUED ? now()->addSeconds($delay) : null,
                'lease_until' => null, 'lease_token' => null,
                'sent_at' => $sent ? now() : null, 'failure_code' => $sent ? null : ($outcomeUnknown ? 'provider-outcome-unknown' : 'delivery-unconfirmed'),
                ...($status === GiftCardDeliveryStatus::QUEUED ? [] : ['delivery_secret' => null]),
            ]);
            if ($sent && $locked->delivered_at === null) {
                $locked->forceFill(['delivered_at' => now()])->save();
            }
        }, 3);
    }

    private function deliveries(int $tenantId, int $cardId): \Illuminate\Database\Eloquent\Builder
    {
        return GiftCardDelivery::query()->where('tenant_id', $tenantId)->where('gift_card_id', $cardId);
    }

    private function describe(GiftCardDelivery $delivery): array
    {
        return [
            'public_id' => $delivery->public_id, 'status' => $delivery->status->key(),
            'attempts' => $delivery->attempts, 'scheduled_at' => $delivery->available_at?->toIso8601String(),
            'sent_at' => $delivery->sent_at?->toIso8601String(), 'failure_code' => $delivery->failure_code,
            'created_at' => $delivery->created_at?->toIso8601String(),
        ];
    }
}
