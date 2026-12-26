<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Cart\App\Models\Cart;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Models\OrderDraft;
use Modules\Invoice\App\Models\OrderDraftReminder;
use Modules\User\App\Models\User;

interface OrderDraftRepositoryInterface
{
    public function recent(int $tenantId): LengthAwarePaginator;

    public function existingRequest(int $tenantId, int $actorId, string $requestKey): ?OrderDraft;

    public function storeDraft(OrderDraft $draft): void;

    public function markPlaced(OrderDraft $draft, Invoice $invoice, CarbonInterface $placedAt): void;

    public function lockDraft(int $tenantId, string $publicId): OrderDraft;

    public function revokeDraft(OrderDraft $draft): void;

    public function withReminder(OrderDraft $draft): OrderDraft;

    public function lockDueReminder(int $tenantId, int $id): ?OrderDraftReminder;

    public function lockReminderDraft(OrderDraftReminder $reminder): ?OrderDraft;

    public function completeReminder(OrderDraftReminder $reminder, bool $sent): void;

    public function forBuyer(int $tenantId, int $buyerId, string $id, bool $lock = false): OrderDraft;

    public function recentConversion(int $tenantId): array;

    public function buyer(int $tenantId, int $buyerId): User;

    public function buyerForReminder(int $tenantId, int $buyerId): ?User;

    public function scheduleReminder(OrderDraft $draft): OrderDraftReminder;

    public function suppressReminder(OrderDraft $draft, CarbonInterface $time): void;

    public function eachDueReminder(callable $dispatch): void;

    public function asCart(OrderDraft $draft): Cart;

    public function placedInvoice(OrderDraft $draft): Invoice;
}
