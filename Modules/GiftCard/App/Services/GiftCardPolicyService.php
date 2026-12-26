<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardPolicyRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardPolicyServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardPolicyStatus;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardPolicy;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final class GiftCardPolicyService implements GiftCardPolicyServiceInterface
{
    public function __construct(private GiftCardRepositoryInterface $cards, private GiftCardPolicyRepositoryInterface $policies) {}

    public function get(int $tenantId, GiftCardType $type): ?GiftCardPolicy
    {
        return $this->policies->queryForTenant($tenantId)->where('card_type', $type->value)->first();
    }

    public function active(int $tenantId, GiftCardType $type): ?GiftCardPolicy
    {
        $policy = $this->get($tenantId, $type);

        return $policy?->status === GiftCardPolicyStatus::ACTIVE ? $policy : null;
    }

    /**
     * Every represented card type must permit stacking. Disabling issuance
     * leaves previously issued cards spendable under their snapshotted rules.
     *
     * @param  list<GiftCard>  $cards
     */
    public function assertStacking(int $tenantId, array $cards): void
    {
        if (count($cards) < 2) {
            return;
        }
        $policies = [];
        foreach ($cards as $card) {
            $type = $card->card_type;
            if (! array_key_exists($type->value, $policies)) {
                $policies[$type->value] = $this->active($tenantId, $type)?->toArray();
            }
            $policy = $policies[$type->value] ?? $card->policy_snapshot ?? [];
            if (! ($policy['stacking_enabled'] ?? true)) {
                throw ValidationException::withMessages(['gift_cards' => __('giftcard::app.stacking_disabled')]);
            }
            $maximum = (int) ($policy['maximum_cards_per_order'] ?? 20);
            if ($maximum > 0 && count($cards) > $maximum) {
                throw ValidationException::withMessages(['gift_cards' => __('giftcard::app.too_many_cards', ['maximum' => $maximum])]);
            }
        }
    }

    public function upsert(int $tenantId, GiftCardType $type, array $data, ?TenantAdmin $actor = null): GiftCardPolicy
    {
        unset($data['tenant_id'],$data['card_type']);
        if (isset($data['status'])) {
            $data['status'] = GiftCardPolicyStatus::fromKey($data['status'])->value;
        }
        foreach (['purchase_refundable', 'stacking_enabled', 'notify_on_issue', 'notify_on_redemption', 'notify_before_expiry'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = (int) (bool) $data[$field];
            }
        }

        return DB::transaction(function () use ($tenantId, $type, $data, $actor): GiftCardPolicy {
            $this->cards->lockTenant($tenantId);
            $policy = $this->get($tenantId, $type);
            $minimum = (string) ($data['minimum_amount'] ?? $policy?->minimum_amount ?? '1.00');
            $maximum = (string) ($data['maximum_amount'] ?? $policy?->maximum_amount ?? '10000.00');
            if (bccomp($minimum, $maximum, 2) > 0) {
                throw ValidationException::withMessages(['maximum_amount' => __('validation.gte.numeric', ['attribute' => 'maximum amount', 'value' => $minimum])]);
            }
            $denominations = array_key_exists('denominations', $data) ? $data['denominations'] : $policy?->denominations;
            foreach ($denominations ?? [] as $denomination) {
                if (bccomp((string) $denomination, $minimum, 2) < 0 || bccomp((string) $denomination, $maximum, 2) > 0) {
                    throw ValidationException::withMessages(['denominations' => __('giftcard::staff.denominations_outside_limits')]);
                }
            }
            if ($actor) {
                $data['updated_by_id'] = $actor->id;
                $data['updated_by_type'] = $actor->getMorphClass();
                if ($policy === null) {
                    $data['created_by_id'] = $actor->id;
                    $data['created_by_type'] = $actor->getMorphClass();
                }
            }

            $updated = $this->policies->savePolicy($tenantId, $type->value, $data);
            app(AuditLogServiceInterface::class)->record('gift_card.policy_updated', $updated, ['card_type' => $type->key()], $actor);

            return $updated;
        }, 3);
    }

    public function snapshot(int $tenantId, GiftCardType $type): array
    {
        return $this->get($tenantId, $type)?->makeHidden(['created_by_id', 'updated_by_id'])->toArray() ?? [];
    }
}
