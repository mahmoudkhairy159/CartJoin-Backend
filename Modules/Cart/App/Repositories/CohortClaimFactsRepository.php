<?php

declare(strict_types=1);

namespace Modules\Cart\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cart\App\Contracts\CohortClaimFactsRepositoryInterface;
use Modules\Cart\App\Models\GuestShoppingSession;

final class CohortClaimFactsRepository extends CustomBaseRepository implements CohortClaimFactsRepositoryInterface
{
    public function model(): string
    {
        return GuestShoppingSession::class;
    }

    public function retain(int $tenantId, int $guestUserId, int $buyerUserId, array $orderIds): void
    {
        foreach ($orderIds as $orderId) {
            DB::table('cohort_guest_claim_facts')->insert(['tenant_id' => $tenantId, 'order_id' => $orderId, 'guest_user_id' => $guestUserId, 'buyer_user_id' => $buyerUserId, 'claimed_at' => now()]);
        }
    }

    public function hasGuestClaim(int $tenantId, int $guestUserId): bool
    {
        return DB::table('cohort_guest_claim_facts')->where('tenant_id', $tenantId)
            ->where('guest_user_id', $guestUserId)->exists();
    }

    public function owner(int $tenantId, int $orderId, string $asOf): ?array
    {
        $row = DB::table('cohort_guest_claim_facts')->where('tenant_id', $tenantId)->where('order_id', $orderId)->where('claimed_at', '<', $asOf)->first();

        return $row ? (array) $row : null;
    }
}
