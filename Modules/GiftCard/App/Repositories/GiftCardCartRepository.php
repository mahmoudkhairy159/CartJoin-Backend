<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\GiftCard\App\Contracts\GiftCardCartRepositoryInterface;
use Modules\GiftCard\App\Models\CartGiftCardApplication;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class GiftCardCartRepository extends TenantScopedRepository implements GiftCardCartRepositoryInterface
{
    public function model(): string
    {
        return CartGiftCardApplication::class;
    }

    private function applications(int $tenantId, int $cartId): Builder
    {
        return $this->queryForTenant($tenantId)->where('cart_id', $cartId);
    }

    public function apply(int $tenantId, int $cartId, int $cardId, int $currencyId, string $amount): CartGiftCardApplication
    {
        $values = ['currency_id' => $currencyId, 'requested_amount' => $amount];
        $application = $this->applications($tenantId, $cartId)->firstOrCreate(
            ['tenant_id' => $tenantId, 'cart_id' => $cartId, 'gift_card_id' => $cardId], $values,
        );
        if (! $application->exists) {
            throw new \RuntimeException('Gift card application could not be saved.');
        }
        if (! $application->wasRecentlyCreated) {
            $this->persist($application->fill($values));
        }

        return $application;
    }

    public function remove(int $tenantId, int $cartId, int $applicationId): void
    {
        if (! $this->applications($tenantId, $cartId)->whereKey($applicationId)->firstOrFail()->delete()) {
            throw new \RuntimeException('Gift card application could not be removed.');
        }
    }

    public function clearCart(int $tenantId, int $cartId): void
    {
        $this->applications($tenantId, $cartId)->delete();
    }

    public function forCart(int $tenantId, int $cartId): Collection
    {
        return $this->applications($tenantId, $cartId)
            ->with(['giftCard' => fn ($query) => $query->where('tenant_id', $tenantId)])->orderBy('id')->get();
    }
}
