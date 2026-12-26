<?php

declare(strict_types=1);

namespace Modules\Cart\App\Repositories;

use App\Support\ApiPagination;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cart\App\Contracts\CartRecoveryRepositoryInterface;
use Modules\Cart\App\Enums\CartRecoveryReason;
use Modules\Cart\App\Enums\CartRecoveryStatus;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartRecoveryWork;

final class CartRecoveryRepository extends CustomBaseRepository implements CartRecoveryRepositoryInterface
{
    public function model(): string
    {
        return CartRecoveryWork::class;
    }

    public function markBuyerAction(Cart $cart, bool $isTest): void
    {
        $cart->forceFill(['buyer_action_revision' => (int) $cart->buyer_action_revision + 1,
            'buyer_action_at' => now(), 'buyer_action_is_test' => (int) $isTest])->save();
    }

    public function startAttempt(CartRecoveryWork $work): void
    {
        $work->increment('attempts');
    }

    public function acceptTest(CartRecoveryWork $work): void
    {
        $work->forceFill(['status' => CartRecoveryStatus::ACCEPTED_TEST->value, 'reason_code' => null, 'accepted_test_at' => now()])->save();
    }

    public function recordFailure(CartRecoveryWork $work, CartRecoveryStatus $status, DateTimeInterface $availableAt): void
    {
        $work->forceFill(['status' => $status->value, 'reason_code' => CartRecoveryReason::ATTEMPT_FAILED->value,
            'available_at' => $availableAt])->save();
    }

    public function markOutcome(CartRecoveryWork $work, CartRecoveryStatus $status, CartRecoveryReason $reason): void
    {
        $work->forceFill(['status' => $status->value, 'reason_code' => $reason->value])->save();
    }

    public function retryNow(CartRecoveryWork $work): void
    {
        $work->forceFill(['available_at' => now()])->save();
    }

    public function chunkCandidates(int $tenantId, callable $consume): void
    {
        Cart::query()->where('tenant_id', $tenantId)->whereNotNull('buyer_action_at')
            ->where('buyer_action_revision', '>', 0)->where('buyer_action_at', '<=', now()->subMinutes(60))->chunkById(100, $consume);
    }

    public function chunkDue(int $tenantId, callable $consume): void
    {
        CartRecoveryWork::query()->where('tenant_id', $tenantId)->whereIn('status', [1, 6])->where('available_at', '<=', now())->chunkById(100, $consume);
    }

    public function findWork(int $tenantId, int $workId, bool $lock = false): CartRecoveryWork
    {
        $query = CartRecoveryWork::query()->where('tenant_id', $tenantId)->whereKey($workId);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    public function episode(Cart $cart): bool
    {
        return CartRecoveryWork::query()->where('tenant_id', $cart->tenant_id)->where('cart_id', $cart->id)
            ->where('action_revision', $cart->buyer_action_revision)->where('channel', 2)->exists();
    }

    public function schedule(array $facts): CartRecoveryWork
    {
        return CartRecoveryWork::create($facts);
    }

    public function acceptedRecently(int $tenantId, int $userId): bool
    {
        return CartRecoveryWork::query()->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->where('accepted_test_at', '>', now()->subDay())->exists();
    }

    public function listing(int $tenantId, int $perPage): LengthAwarePaginator
    {
        return CartRecoveryWork::query()->where('tenant_id', $tenantId)->orderByDesc('id')->paginate(ApiPagination::limit($perPage));
    }

    public function lockStore(int $tenantId): ?object
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Recovery requires an outer transaction.');
        }

        return DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
    }

    public function cart(int $tenantId, int $cartId): ?Cart
    {
        return Cart::query()->where('tenant_id', $tenantId)->whereKey($cartId)->lockForUpdate()->first();
    }

    public function buyer(int $userId): ?object
    {
        return DB::table('users')->where('id', $userId)->lockForUpdate()->first();
    }

    public function related(int $tenantId, int $userId): bool
    {
        return DB::table('tenant_customers')->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->where('is_active', 1)->where('blocked', 0)->lockForUpdate()->first() !== null;
    }

    public function fingerprint(Cart $cart): string
    {
        $items = $cart->items()->where('tenant_id', $cart->tenant_id)->orderBy('id')->get(['id', 'variant_id', 'quantity'])->toArray();

        return hash('sha256', json_encode([(int) $cart->currency_id, $cart->coupon_code, $items], JSON_THROW_ON_ERROR));
    }

    public function action(int $tenantId, int $workId, int $action, ?int $actorId = null, ?string $reason = null, ?string $error = null): void
    {
        DB::table('cart_recovery_actions')->insert(['tenant_id' => $tenantId, 'work_id' => $workId, 'action' => $action,
            'actor_id' => $actorId, 'reason' => $reason, 'error_class' => $error, 'created_at' => now()]);
    }
}
