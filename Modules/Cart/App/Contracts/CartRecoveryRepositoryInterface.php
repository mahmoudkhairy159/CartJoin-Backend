<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Cart\App\Enums\CartRecoveryReason;
use Modules\Cart\App\Enums\CartRecoveryStatus;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartRecoveryWork;

interface CartRecoveryRepositoryInterface
{
    public function markBuyerAction(Cart $cart, bool $isTest): void;

    public function startAttempt(CartRecoveryWork $work): void;

    public function acceptTest(CartRecoveryWork $work): void;

    public function recordFailure(CartRecoveryWork $work, CartRecoveryStatus $status, DateTimeInterface $availableAt): void;

    public function markOutcome(CartRecoveryWork $work, CartRecoveryStatus $status, CartRecoveryReason $reason): void;

    public function retryNow(CartRecoveryWork $work): void;

    public function chunkCandidates(int $tenantId, callable $consume): void;

    public function chunkDue(int $tenantId, callable $consume): void;

    public function findWork(int $tenantId, int $workId, bool $lock = false): CartRecoveryWork;

    public function episode(Cart $cart): bool;

    public function schedule(array $facts): CartRecoveryWork;

    public function acceptedRecently(int $tenantId, int $userId): bool;

    public function listing(int $tenantId, int $perPage): LengthAwarePaginator;

    public function lockStore(int $tenantId): ?object;

    public function cart(int $tenantId, int $cartId): ?Cart;

    public function buyer(int $userId): ?object;

    public function related(int $tenantId, int $userId): bool;

    public function fingerprint(Cart $cart): string;

    public function action(int $tenantId, int $workId, int $action, ?int $actorId = null, ?string $reason = null, ?string $error = null): void;
}
