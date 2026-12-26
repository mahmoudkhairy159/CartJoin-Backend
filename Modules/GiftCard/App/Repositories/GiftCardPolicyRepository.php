<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Modules\GiftCard\App\Contracts\GiftCardPolicyRepositoryInterface;
use Modules\GiftCard\App\Models\GiftCardPolicy;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class GiftCardPolicyRepository extends TenantScopedRepository implements GiftCardPolicyRepositoryInterface
{
    public function model(): string
    {
        return GiftCardPolicy::class;
    }

    public function savePolicy(int $tenantId, int $type, array $values): GiftCardPolicy
    {
        $policy = $this->queryForTenant($tenantId)->where('card_type', $type)->first()
            ?? new GiftCardPolicy(['tenant_id' => $tenantId, 'card_type' => $type]);
        $this->persist($policy->fill($values));

        return $policy;
    }
}
