<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\GiftCard\App\DTOs\IssueGiftCardData;
use Modules\GiftCard\App\Enums\GiftCardPolicyStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Events\GiftCardActivated;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardPolicy;

final class GiftCardIssuanceService
{
    public function __construct(private GiftCardCodeService $codes, private GiftCardLedgerService $ledger, private GiftCardStateService $states) {}

    public function issueCompensatory(int $tenantId, IssueGiftCardData $data): GiftCard
    {
        return $this->issue($tenantId, $data, GiftCardType::COMPENSATORY, GiftCardStatus::ACTIVE);
    }

    public function issuePurchased(int $tenantId, IssueGiftCardData $data, string $purchaseSourceKey, ?int $orderId = null): GiftCard
    {
        return $this->issue($tenantId, $data, GiftCardType::PURCHASED, GiftCardStatus::PENDING_PAYMENT, $purchaseSourceKey, $orderId);
    }

    private function issue(int $tenantId, IssueGiftCardData $data, GiftCardType $type, GiftCardStatus $status, ?string $purchaseSourceKey = null, ?int $orderId = null): GiftCard
    {
        if (bccomp($data->amount, '0.00', 2) <= 0) {
            throw ValidationException::withMessages(['amount' => __('giftcard::app.invalid_amount')]);
        }
        $policy = GiftCardPolicy::query()->where('tenant_id', $tenantId)->where('card_type', $type->value)->where('status', GiftCardPolicyStatus::ACTIVE->value)->first();
        $this->assertPolicyAllows($policy, $data->amount);
        // Generated outside the transaction so the raw secret is only cached once the
        // card row is durably committed — a rollback must not leave a live code for a
        // card that does not exist.
        $raw = $this->codes->generate();
        $issued = false;
        $card = DB::transaction(function () use ($tenantId, $data, $type, $status, $purchaseSourceKey, $orderId, $policy, $raw, &$issued): GiftCard {
            $existing = GiftCard::query()->where('tenant_id', $tenantId)->where('idempotency_key', $data->idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }
            $issued = true;
            $card = GiftCard::query()->create(['tenant_id' => $tenantId, 'public_id' => (string) Str::uuid(), 'card_type' => $type->value, 'code_digest' => $this->codes->digest($tenantId, $raw), 'code_prefix' => $this->codes->prefix($raw), 'code_last_four' => $this->codes->lastFour($raw), 'initial_balance' => $data->amount, 'current_balance' => '0.00', 'currency_id' => $data->currencyId, 'lifecycle_status' => $status->value, 'purchaser_user_id' => $data->purchaserUserId, 'purchase_order_id' => $orderId, 'recipient_email' => $data->recipientEmail, 'recipient_name' => $data->recipientName, 'gift_message' => $data->giftMessage, 'policy_snapshot' => $policy?->toArray() ?? [], 'idempotency_key' => $data->idempotencyKey, 'purchase_source_key' => $purchaseSourceKey, 'expires_at' => $this->expiryFor($policy), 'activated_at' => $status === GiftCardStatus::ACTIVE ? now() : null]);
            if ($status === GiftCardStatus::ACTIVE) {
                $this->ledger->append($card, GiftCardTransactionType::COMPENSATORY_CREDIT, $data->amount, 'issue:'.$data->idempotencyKey, 'issue:'.$data->idempotencyKey, ['reason' => $data->reason]);
            }

            return $card->refresh();
        }, 3);
        if ($issued) {
            $this->stashDeliverySecret($card, $raw);
        }

        return $card;
    }

    /**
     * Enforce the tenant's issue-time policy. Absent policy means unrestricted —
     * conservative defaults are the tenant's to configure, not this module's to invent.
     */
    private function assertPolicyAllows(?GiftCardPolicy $policy, string $amount): void
    {
        if ($policy === null) {
            return;
        }
        if ($policy->minimum_amount !== null && bccomp($amount, (string) $policy->minimum_amount, 2) < 0) {
            throw ValidationException::withMessages(['amount' => __('giftcard::app.amount_below_minimum', ['minimum' => (string) $policy->minimum_amount])]);
        }
        if ($policy->maximum_amount !== null && bccomp($amount, (string) $policy->maximum_amount, 2) > 0) {
            throw ValidationException::withMessages(['amount' => __('giftcard::app.amount_above_maximum', ['maximum' => (string) $policy->maximum_amount])]);
        }
        $denominations = array_filter((array) ($policy->denominations ?? []), static fn ($value) => is_scalar($value));
        if ($denominations !== [] && ! array_filter($denominations, static fn ($value) => bccomp($amount, (string) $value, 2) === 0)) {
            throw ValidationException::withMessages(['amount' => __('giftcard::app.amount_not_a_denomination')]);
        }
    }

    /**
     * A purchased card's expiry window starts when value becomes spendable, not
     * when the pending row was created — an unpaid card must not burn its term.
     */
    private function restampExpiryFromSnapshot(GiftCard $card): void
    {
        $days = (int) (($card->policy_snapshot['expiry_days'] ?? 0));
        if ($days > 0) {
            $card->forceFill(['expires_at' => now()->addDays($days)])->save();
        }
    }

    private function expiryFor(?GiftCardPolicy $policy): ?Carbon
    {
        $days = (int) ($policy?->expiry_days ?? 0);

        return $days > 0 ? now()->addDays($days) : null;
    }

    /**
     * The raw code is never persisted. It lives only in an encrypted cache entry
     * that DeliverGiftCardJob pulls exactly once; the TTL must outlive a pending
     * purchase awaiting payment capture.
     */
    private function stashDeliverySecret(GiftCard $card, string $raw): void
    {
        Cache::put('gift-card-delivery:'.$card->public_id, Crypt::encryptString($raw), now()->addHours((int) config('giftcard.delivery_secret_ttl_hours', 720)));
    }

    public function activatePurchased(int $tenantId, string $sourceEventKey): GiftCard
    {
        return DB::transaction(function () use ($tenantId, $sourceEventKey): GiftCard {
            $card = GiftCard::query()->where('tenant_id', $tenantId)->where('purchase_source_key', $sourceEventKey)->lockForUpdate()->firstOrFail();
            if ($card->lifecycle_status === GiftCardStatus::ACTIVE) {
                return $card;
            }
            $this->states->transition($card, GiftCardStatus::PENDING_ACTIVATION);
            $this->ledger->append($card, GiftCardTransactionType::ACTIVATION_CREDIT, (string) $card->initial_balance, 'activate:'.$sourceEventKey, $sourceEventKey);
            $this->states->transition($card, GiftCardStatus::ACTIVE);
            $this->restampExpiryFromSnapshot($card);
            GiftCardActivated::dispatch($tenantId, (string) $card->public_id, (string) $card->initial_balance);

            return $card->refresh();
        }, 3);
    }
}
