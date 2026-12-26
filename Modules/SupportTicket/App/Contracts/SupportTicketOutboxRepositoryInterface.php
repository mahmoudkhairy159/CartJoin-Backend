<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Contracts;

use Illuminate\Support\Collection;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\SupportTicket\App\Models\SupportTicketActivity;
use Modules\User\App\Models\User;

interface SupportTicketOutboxRepositoryInterface
{
    public function recordActivity(SupportTicket $ticket, array $attributes): SupportTicketActivity;

    public function owner(int $customerId): ?User;

    public function canNotifyCustomer(int $customerId): bool;

    public function activeAdmins(): Collection;

    public function enqueue(array $rows): void;

    public function pendingIds(): Collection;

    public function lockPending(int $id): ?object;

    public function ticketForActivity(int $activityId): ?SupportTicket;

    public function markDelivered(int $id): void;

    public function retryLater(int $id): void;
}
