<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\SupportTicket\App\Contracts\SupportTicketOutboxRepositoryInterface;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\SupportTicket\App\Models\SupportTicketActivity;
use Modules\User\App\Models\User;

final class SupportTicketOutboxRepository implements SupportTicketOutboxRepositoryInterface
{
    public function recordActivity(SupportTicket $ticket, array $attributes): SupportTicketActivity
    {
        $activity = $ticket->activities()->make($attributes);
        if (! $activity->save()) {
            throw new \RuntimeException('Support ticket activity could not be saved.');
        }

        return $activity;
    }

    public function owner(int $customerId): ?User
    {
        return User::query()->find($customerId);
    }

    public function canNotifyCustomer(int $customerId): bool
    {
        return User::query()->where('is_active', 1)->where('blocked', 0)
            ->whereNull('deleted_by_user_at')->whereKey($customerId)->exists();
    }

    public function activeAdmins(): Collection
    {
        return Admin::query()->with('role')->where('is_active', 1)->where('blocked', 0)->get();
    }

    public function enqueue(array $rows): void
    {
        DB::table('support_ticket_outbox')->insert($rows);
    }

    public function pendingIds(): Collection
    {
        return $this->due()->orderBy('id')->limit(200)->pluck('id');
    }

    public function lockPending(int $id): ?object
    {
        return $this->due()->where('id', $id)->lockForUpdate()->first();
    }

    public function ticketForActivity(int $activityId): ?SupportTicket
    {
        return SupportTicket::query()->whereIn('id', SupportTicketActivity::query()
            ->whereKey($activityId)->select('ticket_id'))->first();
    }

    public function markDelivered(int $id): void
    {
        DB::table('support_ticket_outbox')->where('id', $id)->whereNull('delivered_at')->update(['delivered_at' => now()]);
    }

    public function retryLater(int $id): void
    {
        $this->due()->where('id', $id)->increment('attempts', 1, ['available_at' => now()->addMinutes(10)]);
    }

    private function due(): Builder
    {
        return DB::table('support_ticket_outbox')->whereNull('delivered_at')->where('available_at', '<=', now());
    }
}
