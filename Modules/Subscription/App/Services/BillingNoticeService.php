<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;
use Modules\Subscription\App\Jobs\DeliverBillingNoticeJob;
use Modules\Subscription\App\Repositories\BillingNoticeRepository;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;

final readonly class BillingNoticeService implements BillingNoticeServiceInterface
{
    public function __construct(private BillingNoticeRepository $repository, private TenantAdminServiceInterface $admins, private NotificationServiceInterface $notifications) {}

    public function enqueue(int $tenantId, string $sourceKey, string $action, array $data): void
    {
        $notice = $this->repository->enqueue($tenantId, $sourceKey, $action, $data);
        if ($notice->wasRecentlyCreated) {
            DB::afterCommit(fn () => $this->dispatch($tenantId, (int) $notice->id));
        }
    }

    private function dispatch(int $tenantId, int $noticeId): void
    {
        try {
            DeliverBillingNoticeJob::dispatch($tenantId, $noticeId);
        } catch (\Throwable $exception) {
            report($exception);
        }
        // The committed outbox remains available if the queue or recipient is unavailable.
    }

    public function retryPending(): int
    {
        $pending = $this->repository->pending();
        foreach ($pending as $notice) {
            $this->dispatch((int) $notice->tenant_id, (int) $notice->id);
        }

        return count($pending);
    }

    public function processReminders(): int
    {
        $count = 0;
        foreach ([7, 1] as $days) {
            foreach ($this->repository->trialsEnding($days) as $subscription) {
                $this->enqueue((int) $subscription->tenant_id, 'trial:'.$subscription->trial_ends_at->toDateString().':'.$days, 'trial_ending_'.$days, []);
                $count++;
            }
        }

        return $count;
    }

    public function deliver(int $tenantId, int $noticeId): void
    {
        DB::transaction(function () use ($tenantId, $noticeId): void {
            $notice = $this->repository->lock($tenantId, $noticeId);
            if ($notice->sent_at !== null) {
                return;
            }
            $translations = [];
            foreach (['en', 'ar'] as $locale) {
                $translations[$locale] = ['title' => trans('subscription::app.notice-title', [], $locale), 'message' => trans('subscription::app.notices.'.$notice->action, [], $locale)];
            }
            $owners = $this->admins->ownersForTenant($tenantId);
            if ($owners->isEmpty()) {
                throw new \RuntimeException('No active owner is available for the billing notice.');
            }
            foreach ($owners as $owner) {
                $this->notifications->sendToUser($owner, $translations['en']['title'], $translations['en']['message'], ['database'],
                    [...$notice->data, '_notification_tenant_id' => $tenantId, 'url' => '/subscription', 'type' => 'subscription_update', 'translations' => $translations]);
            }
            $notice->update(['sent_at' => now()]);
        });
    }
}
