<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Modules\GiftCard\App\Contracts\GiftCardPolicyRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardPolicyStatus;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Models\GiftCardPolicy;

final class GiftCardPolicyService
{
    public function __construct(private GiftCardPolicyRepositoryInterface $policies) {}

    public function get(int $tenantId, GiftCardType $type): ?GiftCardPolicy
    {
        return $this->policies->queryForTenant($tenantId)->where('card_type', $type->value)->first();
    }

    public function upsert(int $tenantId, GiftCardType $type, array $data): GiftCardPolicy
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

        return GiftCardPolicy::query()->updateOrCreate(['tenant_id' => $tenantId, 'card_type' => $type->value], $data);
    }

    public function snapshot(int $tenantId, GiftCardType $type): array
    {
        return $this->get($tenantId, $type)?->makeHidden(['created_by_id', 'updated_by_id'])->toArray() ?? [];
    }
}
