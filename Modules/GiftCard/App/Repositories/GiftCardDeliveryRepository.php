<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\GiftCard\App\Contracts\GiftCardDeliveryRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardDeliveryStatus;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardDelivery;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class GiftCardDeliveryRepository extends TenantScopedRepository implements GiftCardDeliveryRepositoryInterface
{
    public function model(): string
    {
        return GiftCardDelivery::class;
    }

    private function deliveries(int $tenantId, int $cardId): Builder
    {
        return $this->queryForTenant($tenantId)->where('gift_card_id', $cardId);
    }

    public function stage(GiftCard $card, array $values): GiftCardDelivery
    {
        $generation = (int) $this->deliveries((int) $card->tenant_id, (int) $card->id)->max('generation') + 1;
        $delivery = new GiftCardDelivery([
            'tenant_id' => $card->tenant_id, 'gift_card_id' => $card->id, 'generation' => $generation,
        ] + $values);
        $this->persist($delivery);

        return $delivery;
    }

    public function updateDelivery(GiftCardDelivery $delivery, array $changes): void
    {
        $this->persist($delivery->fill($changes));
    }

    public function latestLocked(GiftCard $card): ?GiftCardDelivery
    {
        return $this->deliveries((int) $card->tenant_id, (int) $card->id)->latest('generation')->lockForUpdate()->first();
    }

    public function history(int $tenantId, int $cardId): Builder
    {
        return $this->deliveries($tenantId, $cardId)->latest('generation')->limit(30);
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

    public function due(int $tenantId): iterable
    {
        return $this->queryForTenant($tenantId)->where(function (Builder $query): void {
            $query->where(fn ($queued) => $queued->where('status', GiftCardDeliveryStatus::QUEUED->value)->where('available_at', '<=', now()))
                ->orWhere(fn ($sending) => $sending->where('status', GiftCardDeliveryStatus::SENDING->value)->where('lease_until', '<=', now()));
        })->select(['id', 'public_id'])->lazyById(100);
    }

    public function candidate(int $tenantId, string $publicId): ?GiftCardDelivery
    {
        return $this->queryForTenant($tenantId)->where('public_id', $publicId)->first(['id', 'gift_card_id']);
    }

    public function lockDelivery(int $tenantId, int $cardId, int $id, ?string $lease = null): ?GiftCardDelivery
    {
        return $this->deliveries($tenantId, $cardId)->whereKey($id)
            ->when($lease !== null, fn ($query) => $query->where('lease_token', $lease))->lockForUpdate()->first();
    }
}
