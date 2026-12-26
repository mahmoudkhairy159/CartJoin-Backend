<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Subscription\App\Contracts\BillingNoticeRepositoryInterface;
use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\BillingNoticeChannel;
use Modules\Subscription\App\Enums\BillingNoticeDeliveryStatus as DeliveryStatus;
use Modules\Subscription\App\Enums\BillingNoticeMode;
use Modules\Subscription\App\Jobs\DeliverBillingNoticeJob;
use Modules\Subscription\App\Mail\BillingMessage;
use Modules\Subscription\App\Models\SubscriptionNotice;
use Modules\Subscription\App\Models\SubscriptionNoticeDelivery;
use Modules\Subscription\App\Models\TenantSubscription;
use Modules\Subscription\App\Support\SubscriptionAccess;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class BillingNoticeService implements BillingNoticeServiceInterface
{
    private const RETRY_COOLDOWN_MINUTES = 5;

    private const PERIOD_EVENTS = [
        'enrolled', 'activation_required', 'merchant_provisioned', 'trial_expired',
        'sales_restricted', 'access_restored', 'cancelled', 'scheduled_change_blocked',
    ];

    private const INVOICE_EVENTS = [
        'test_payment_declined', 'test_payment_paid', 'paid_unprovisioned', 'paid_invoice_reconciled', 'plan_applied', 'invoice_voided',
        'renewal_due', 'renewal_invoice_blocked', 'live_payment_paid', 'live_payment_declined',
    ];

    private const STATEFUL_EVENTS = [
        'trial_ending_7', 'trial_ending_1', 'renewal_ending_7', 'renewal_ending_1', 'grace_ending_1', 'renewal_due', 'trial_expired', 'activation_required',
        'sales_restricted', 'access_restored', 'cancellation_scheduled', 'cancelled', 'scheduled_change_blocked',
        'renewal_invoice_blocked', 'quota_80', 'quota_100',
    ];

    public function __construct(
        private BillingNoticeRepositoryInterface $repository,
        private SubscriptionRepositoryInterface $subscriptions,
        private BillingNoticeSettingsService $settings,
        private NotificationServiceInterface $notifications,
        private EntitlementServiceInterface $entitlements,
        private SubscriptionServiceInterface $billing,
    ) {}

    public function recordAudit(int $tenantId, int $auditId, string $action, array $data): void
    {
        $periodEvent = in_array($action, self::PERIOD_EVENTS, true);
        $invoiceEvent = in_array($action, self::INVOICE_EVENTS, true);
        if (! $periodEvent && ! $invoiceEvent && ! in_array($action, ['change_confirmed', 'cancellation_scheduled', 'cancellation_revoked', 'scheduled_change_cancelled'], true)) {
            return;
        }
        $subscription = $this->repository->subscriptionSnapshot($tenantId);
        if ($action === 'enrolled' && ($data['trial_started'] ?? null) === false) {
            $action = 'activation_required';
        }

        $event = array_intersect_key($data, array_flip(['invoice_id', 'plan_id', 'trial_ends_at']));
        if ($subscription !== null) {
            $event += $this->period($subscription);
        }
        $key = match (true) {
            $invoiceEvent && ! empty($data['invoice_id']) => $action.':invoice:'.(int) $data['invoice_id'],
            $periodEvent && $subscription !== null => $action.':period:'.$subscription->id.':'.$subscription->period_ends_at->timestamp.':'.($data['plan_id'] ?? ''),
            default => 'audit:'.$auditId,
        };
        $this->enqueue($tenantId, $key, $action, $event);
    }

    public function enqueue(int $tenantId, string $sourceKey, string $action, array $data): void
    {
        DB::transaction(function () use ($tenantId, $sourceKey, $action, $data): void {
            $this->repository->lockTenant($tenantId);
            $email = BillingNoticeSettingsService::emailEnabled() && $this->repository->mode($tenantId) === BillingNoticeMode::IN_APP_AND_EMAIL;
            $notice = $this->repository->enqueue($tenantId, $sourceKey, $action, $data, $email);
            if ($notice->wasRecentlyCreated) {
                $this->prepareDeliveries($notice);
                DB::afterCommit(fn () => $this->dispatch($tenantId, (int) $notice->id));
            }
        });
    }

    public function queueQuotaWarnings(int $tenantId, string $resource): void
    {
        $subscription = $this->repository->subscriptionSnapshot($tenantId);
        if ($subscription === null) {
            return;
        }
        $limit = (int) SubscriptionCapacityPacks::limit($subscription->plan, $resource, $subscription->capacity_packs ?? []);
        if ($limit < 1 || ! SubscriptionAccess::describe($subscription, $this->subscriptions->tenantActive($tenantId), now())['new_sales_allowed']) {
            return;
        }

        $used = $resource === 'orders'
            ? $this->subscriptions->orderUsage($tenantId, $subscription->getRawOriginal('period_starts_at'), true)
            : $this->subscriptions->resourceUsage($tenantId, $resource, true);
        $period = $this->period($subscription);
        foreach ([80, 100] as $threshold) {
            if ($used * 100 >= $limit * $threshold) {
                $key = implode(':', ['quota', $subscription->id, $subscription->plan_id, $subscription->period_ends_at->timestamp, $resource, $threshold]);
                $this->enqueue($tenantId, $key, 'quota_'.$threshold, $period + [
                    'plan_id' => (int) $subscription->plan_id,
                    'resource' => $resource,
                    'threshold' => $threshold,
                ]);
            }
        }
    }

    public function retryPending(): int
    {
        $retryBefore = now()->subMinutes(self::RETRY_COOLDOWN_MINUTES);
        $recentSince = now()->subDay();
        $this->repository->reconcileInterrupted();
        $candidates = $this->repository->pending($retryBefore, $recentSince)->toBase()
            ->concat($this->repository->recoverableFailures($retryBefore, $recentSince))->unique('id');
        $count = 0;
        foreach ($candidates as $candidate) {
            try {
                $count += (int) $this->scheduleAutomaticRetry((int) $candidate->tenant_id, (int) $candidate->id, $retryBefore, $recentSince);
            } catch (ModelNotFoundException) {
                // Tenant removal can race with the recovery scan.
            }
        }

        return $count;
    }

    private function scheduleAutomaticRetry(int $tenantId, int $noticeId, Carbon $retryBefore, Carbon $recentSince): bool
    {
        return DB::transaction(function () use ($tenantId, $noticeId, $retryBefore, $recentSince): bool {
            $this->repository->lockTenant($tenantId);
            $notice = $this->repository->lock($tenantId, $noticeId);
            if ($notice->updated_at->gt($retryBefore)) {
                return false;
            }

            $deliveries = $this->repository->deliveries($notice);
            $failures = $deliveries->filter(fn (SubscriptionNoticeDelivery $delivery): bool => $delivery->status === DeliveryStatus::FAILED
                && $delivery->attempts < 3 && $delivery->created_at->gte($recentSince) && $delivery->updated_at->lte($retryBefore));
            $pending = $notice->sent_at === null && ($deliveries->contains('status', DeliveryStatus::PENDING)
                || ($deliveries->isEmpty() && $notice->created_at->gte($recentSince)));
            if (! $pending && $failures->isEmpty()) {
                $this->markProcessed($notice, $deliveries);

                return false;
            }

            $this->queueRetry($notice, $failures);

            return true;
        }, 3);
    }

    public function processReminders(): int
    {
        $count = 0;
        foreach ([7, 1] as $days) {
            foreach ($this->repository->trialsEnding($days) as $subscription) {
                if ($subscription->plan->trial_days < $days) {
                    continue;
                }
                $key = 'trial:'.$subscription->id.':'.$subscription->trial_ends_at->timestamp.':'.$days;
                $this->enqueue((int) $subscription->tenant_id, $key, 'trial_ending_'.$days,
                    $this->period($subscription) + ['deadline' => $subscription->trial_ends_at->toIso8601String()]);
                $count++;
            }
        }
        foreach ([7, 1] as $days) {
            foreach ($this->repository->renewalsEnding($days) as $subscription) {
                $tenantId = (int) $subscription->tenant_id;
                if (! $this->subscriptions->tenantActive($tenantId)
                    || ($days === 7 && $subscription->period_ends_at->lte(now()->addDays(1)))) {
                    continue;
                }
                $key = 'pre-renewal:'.$subscription->id.':'.$subscription->period_ends_at->timestamp.':'.$days;
                $this->enqueue($tenantId, $key, 'renewal_ending_'.$days, $this->period($subscription)
                    + ['deadline' => $subscription->period_ends_at->toIso8601String()]);
                $count++;
            }
        }
        foreach ($this->repository->paidGraceCandidates() as $subscription) {
            $tenantId = (int) $subscription->tenant_id;
            $access = SubscriptionAccess::describe($subscription, $this->subscriptions->tenantActive($tenantId), now());
            if ($access['state'] !== 'grace' || $access['grace_ends_at'] === null) {
                continue;
            }
            $key = 'grace:'.$subscription->id.':'.$subscription->period_ends_at->timestamp.':1';
            $this->enqueue($tenantId, $key, 'grace_ending_1',
                $this->period($subscription) + ['deadline' => $access['grace_ends_at']]);
            $count++;
        }

        return $count;
    }

    public function deliver(int $tenantId, int $noticeId): void
    {
        $deliveries = DB::transaction(function () use ($tenantId, $noticeId): array {
            $this->repository->lockTenant($tenantId);
            $notice = $this->repository->lock($tenantId, $noticeId);
            if ($notice->sent_at !== null) {
                return [];
            }
            $deliveries = $this->repository->deliveries($notice);
            if ($deliveries->isEmpty()) {
                if (! $this->relevant($notice)) {
                    $notice->update(['sent_at' => now()]);

                    return [];
                }
                $this->prepareDeliveries($notice);
                $deliveries = $this->repository->deliveries($notice);
            }
            if ($deliveries->isEmpty()) {
                throw new \RuntimeException('No active owner or billing delegate is available for the billing notice.');
            }

            return $deliveries->where('status', DeliveryStatus::PENDING)->modelKeys();
        }, 3);

        foreach ($deliveries as $id) {
            $this->deliverTo($tenantId, $noticeId, (int) $id);
        }
        DB::transaction(function () use ($tenantId, $noticeId): void {
            $notice = $this->repository->lock($tenantId, $noticeId);
            $this->markProcessed($notice, $this->repository->deliveries($notice));
        }, 3);
    }

    private function markProcessed(SubscriptionNotice $notice, Collection $deliveries): void
    {
        if ($notice->sent_at === null && $deliveries->isNotEmpty()
            && $deliveries->whereIn('status', [DeliveryStatus::PENDING, DeliveryStatus::SENDING])->isEmpty()) {
            $notice->update(['sent_at' => now()]);
        }
    }

    public function history(int $tenantId): array
    {
        if (! $this->subscriptions->tenantExists($tenantId)) {
            throw new ModelNotFoundException;
        }
        $page = $this->repository->history($tenantId);

        return [
            'data' => $page->getCollection()->map($this->entry(...))->all(),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'per_page' => $page->perPage(),
            ],
        ];
    }

    public function retry(int $tenantId, int $noticeId): array
    {
        return DB::transaction(function () use ($tenantId, $noticeId): array {
            $this->repository->lockTenant($tenantId);
            $notice = $this->repository->lock($tenantId, $noticeId);
            $deliveries = $this->repository->deliveries($notice);
            $knownFailures = $deliveries->where('status', DeliveryStatus::FAILED);
            if (! $this->canRetry($notice, $deliveries)) {
                throw ValidationException::withMessages(['notice' => __('subscription::notices.no_retryable_delivery')]);
            }
            $this->queueRetry($notice, $knownFailures);
            $this->subscriptions->audit($tenantId, 'notice_retry_requested', ['notice_id' => $noticeId]);

            return $this->entry($notice->setRelation('deliveries', $deliveries));
        }, 3);
    }

    private function queueRetry(SubscriptionNotice $notice, iterable $failures): void
    {
        foreach ($failures as $delivery) {
            $delivery->update(['status' => DeliveryStatus::PENDING]);
        }
        // Keep a pending event discoverable and put its next queue attempt behind older work.
        $notice->sent_at = null;
        $notice->touch();
        DB::afterCommit(fn () => $this->dispatch((int) $notice->tenant_id, (int) $notice->id));
    }

    private function canRetry(SubscriptionNotice $notice, Collection $deliveries): bool
    {
        return $deliveries->contains('status', DeliveryStatus::FAILED)
            || ($notice->sent_at === null && $notice->updated_at->lte(now()->subMinutes(self::RETRY_COOLDOWN_MINUTES))
                && ($deliveries->isEmpty() || $deliveries->contains('status', DeliveryStatus::PENDING)));
    }

    private function prepareDeliveries(SubscriptionNotice $notice): void
    {
        foreach ($this->repository->eligibleAccounts((int) $notice->tenant_id) as $account) {
            if (! $this->settings->isRecipient($account)) {
                continue;
            }
            $this->repository->addDelivery($notice, (int) $account->id, BillingNoticeChannel::IN_APP);
            if ($notice->email_requested) {
                $this->repository->addDelivery($notice, (int) $account->id, BillingNoticeChannel::EMAIL, $this->settings->verifiedHash($account));
            }
        }
    }

    private function deliverTo(int $tenantId, int $noticeId, int $id): void
    {
        try {
            $email = DB::transaction(fn () => $this->prepareDelivery($tenantId, $noticeId, $id), 3);
        } catch (\Throwable) {
            $this->finishDelivery($tenantId, $noticeId, $id, DeliveryStatus::PENDING, DeliveryStatus::FAILED, true);
            logger()->warning('Billing notice preparation failed.', ['tenant_id' => $tenantId, 'notice_id' => $noticeId, 'delivery_id' => $id]);

            return;
        }
        if ($email === null) {
            return;
        }

        try {
            $mailer = Mail::mailer();
            $message = (new BillingMessage($email['title'], $email['body'], $email['locale'], $this->dashboardUrl()))->to($email['address']);
        } catch (\Throwable) {
            $this->finishDelivery($tenantId, $noticeId, $id, DeliveryStatus::SENDING, DeliveryStatus::FAILED);

            return;
        }
        try {
            $status = $mailer->send($message) === null ? DeliveryStatus::FAILED : DeliveryStatus::SENT;
        } catch (\Throwable) {
            // Acceptance may have occurred before a transport or listener failed.
            $status = DeliveryStatus::UNCERTAIN;
        }
        $this->finishDelivery($tenantId, $noticeId, $id, DeliveryStatus::SENDING, $status);
    }

    private function prepareDelivery(int $tenantId, int $noticeId, int $id): ?array
    {
        $this->repository->lockTenant($tenantId);
        $notice = $this->repository->lock($tenantId, $noticeId);
        $delivery = $this->repository->lockDelivery($tenantId, $noticeId, $id);
        if ($delivery->status !== DeliveryStatus::PENDING) {
            return null;
        }
        $account = $this->repository->eligibleAccount($tenantId, (int) $delivery->admin_id);
        if ($account === null || ! $this->settings->isRecipient($account) || ! $this->relevant($notice)) {
            $delivery->update(['status' => DeliveryStatus::SKIPPED]);

            return null;
        }
        $locale = BillingNoticeSettingsService::locale($account);
        $translations = $this->translations($notice);
        if ($delivery->channel === BillingNoticeChannel::IN_APP) {
            $this->notifications->storeBillingInbox($tenantId, (int) $account->id, $translations, $locale);
            $delivery->update(['status' => DeliveryStatus::SENT, 'attempts' => $delivery->attempts + 1]);

            return null;
        }
        $address = $this->emailAddress($account, $delivery);
        if ($address === null) {
            $delivery->update(['status' => DeliveryStatus::SKIPPED]);

            return null;
        }
        $delivery->update(['status' => DeliveryStatus::SENDING, 'attempts' => $delivery->attempts + 1]);

        return [
            'address' => $address,
            'locale' => $locale,
            'title' => $translations[$locale]['title'],
            'body' => $translations[$locale]['message']."\n\n".trans('subscription::notices.open_billing', [], $locale),
        ];
    }

    private function emailAddress(TenantAdmin $account, SubscriptionNoticeDelivery $delivery): ?string
    {
        $hash = $this->settings->verifiedHash($account);
        if (! BillingNoticeSettingsService::emailEnabled()
            || $this->repository->mode((int) $account->tenant_id) !== BillingNoticeMode::IN_APP_AND_EMAIL
            || $hash === null || $delivery->address_hash !== $hash) {
            return null;
        }

        return BillingNoticeSettingsService::address($account);
    }

    private function finishDelivery(int $tenantId, int $noticeId, int $id, DeliveryStatus $expected, DeliveryStatus $status, bool $countAttempt = false): void
    {
        DB::transaction(function () use ($tenantId, $noticeId, $id, $expected, $status, $countAttempt): void {
            $delivery = $this->repository->lockDelivery($tenantId, $noticeId, $id);
            if ($delivery->status === $expected) {
                $delivery->update(['status' => $status, 'attempts' => $delivery->attempts + (int) $countAttempt]);
            }
        });
    }

    private function relevant(SubscriptionNotice $notice): bool
    {
        if (! in_array($notice->action, self::STATEFUL_EVENTS, true)) {
            return true;
        }
        $tenantId = (int) $notice->tenant_id;
        $subscription = $this->repository->subscriptionSnapshot($tenantId);
        $data = $notice->data;
        if ($subscription === null || (isset($data['subscription_id']) && (int) $data['subscription_id'] !== (int) $subscription->id)
            || (isset($data['period_end']) && $data['period_end'] !== $subscription->period_ends_at->toIso8601String())) {
            return false;
        }
        $now = now();
        $access = SubscriptionAccess::describe($subscription, $this->subscriptions->tenantActive($tenantId), $now);
        $state = $access['state'];

        return match ($notice->action) {
            'trial_ending_7', 'trial_ending_1' => $state === 'trialing'
                && $this->reminderStillDue($notice, SubscriptionAccess::trialDeadline($subscription), $now),
            'renewal_ending_7', 'renewal_ending_1' => $state === 'active' && ! $subscription->cancel_at_period_end
                && $subscription->prepaid_invoice_id === null && $this->reminderStillDue($notice, $subscription->period_ends_at, $now),
            'grace_ending_1' => $state === 'grace' && $subscription->paid_grace_ends_at !== null
                && $this->reminderStillDue($notice, $subscription->paid_grace_ends_at, $now),
            'renewal_due', 'scheduled_change_blocked', 'renewal_invoice_blocked' => in_array($state, ['grace', 'sales_restricted'], true)
                && $this->billing->renewalNoticeStillApplies($subscription, $notice->action, isset($data['plan_id']) ? (int) $data['plan_id'] : null,
                    isset($data['invoice_id']) ? (int) $data['invoice_id'] : null),
            'quota_80', 'quota_100' => $access['new_sales_allowed'] && $this->quotaStillReached($notice, $subscription),
            'trial_expired' => $state === 'trial_expired',
            'activation_required' => $state === 'activation_required',
            'sales_restricted' => $state === 'sales_restricted',
            'access_restored' => $access['new_sales_allowed'],
            'cancellation_scheduled' => $subscription->cancel_at_period_end && $subscription->period_ends_at->gt($now) && $state !== 'cancelled',
            'cancelled' => $state === 'cancelled',
        };
    }

    private function reminderStillDue(SubscriptionNotice $notice, CarbonInterface $deadline, Carbon $now): bool
    {
        if (isset($notice->data['deadline']) && ! $deadline->equalTo(Carbon::parse($notice->data['deadline']))) {
            return false;
        }
        $weekReminder = in_array($notice->action, ['trial_ending_7', 'renewal_ending_7'], true);

        return $deadline->gt($weekReminder ? $now->copy()->addDay() : $now)
            && $deadline->lte($now->copy()->addDays($weekReminder ? 7 : 1));
    }

    private function quotaStillReached(SubscriptionNotice $notice, TenantSubscription $subscription): bool
    {
        $resource = $notice->data['resource'] ?? null;
        // Historic quota events encode the plan in the source key instead of the payload.
        $planId = $notice->data['plan_id'] ?? (str_starts_with($notice->source_key, 'quota:') ? (explode(':', $notice->source_key)[2] ?? null) : null);
        if ((int) $planId !== (int) $subscription->plan_id || ! in_array($resource, ['products', 'staff', 'vendors', 'branches', 'orders'], true)
            || ($resource === 'vendors' && ! $this->entitlements->marketplaceAllowed((int) $notice->tenant_id))) {
            return false;
        }
        $limit = (int) SubscriptionCapacityPacks::limit($subscription->plan, $resource, $subscription->capacity_packs ?? []);
        $threshold = $notice->action === 'quota_80' ? 80 : 100;

        $used = $resource === 'orders'
            ? $this->subscriptions->orderUsage((int) $notice->tenant_id, $subscription->getRawOriginal('period_starts_at'))
            : $this->subscriptions->resourceUsage((int) $notice->tenant_id, $resource);

        return $limit > 0 && $used * 100 >= $limit * $threshold;
    }

    private function translations(SubscriptionNotice $notice): array
    {
        $translations = [];
        foreach (['en', 'ar'] as $locale) {
            $resource = $notice->data['resource'] ?? null;
            $key = 'subscription::notices.events.'.$notice->action;
            $message = trans($key, [
                'resource' => in_array($resource, ['products', 'staff', 'vendors', 'branches', 'orders'], true) ? trans('subscription::notices.resources.'.$resource, [], $locale) : '',
            ], $locale);
            if ($message === $key) {
                $message = trans('subscription::app.notices.'.$notice->action, [], $locale);
            }
            if (isset($notice->data['deadline'])) {
                $message .= ' '.trans('subscription::notices.deadline', ['date' => Carbon::parse($notice->data['deadline'])->utc()->format('Y-m-d H:i T')], $locale);
            }
            $translations[$locale] = ['title' => trans('subscription::app.notice-title', [], $locale), 'message' => $message];
        }

        return $translations;
    }

    private function period(TenantSubscription $subscription): array
    {
        return ['subscription_id' => (int) $subscription->id, 'period_end' => $subscription->period_ends_at->toIso8601String()];
    }

    private function entry(SubscriptionNotice $notice): array
    {
        return [
            'id' => (int) $notice->id,
            'action' => $notice->action,
            'created_at' => $notice->created_at->toIso8601String(),
            'processed_at' => $notice->sent_at?->toIso8601String(),
            'can_retry' => $this->canRetry($notice, $notice->deliveries),
            'deliveries' => $notice->deliveries->map(fn (SubscriptionNoticeDelivery $delivery): array => [
                'id' => (int) $delivery->id,
                'channel' => $delivery->channel->value,
                'status' => strtolower($delivery->status->name),
                'attempts' => $delivery->attempts,
                'updated_at' => $delivery->updated_at->toIso8601String(),
            ])->all(),
        ];
    }

    private function dispatch(int $tenantId, int $noticeId): void
    {
        try {
            DeliverBillingNoticeJob::dispatch($tenantId, $noticeId);
        } catch (\Throwable) {
            logger()->warning('Billing notice delivery deferred.', ['tenant_id' => $tenantId, 'notice_id' => $noticeId]);
        }
    }

    private function dashboardUrl(): ?string
    {
        $base = (string) config('subscription.dashboard_url');
        $parts = parse_url($base);
        if (filter_var($base, FILTER_VALIDATE_URL) === false || ($parts['scheme'] ?? null) !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        return rtrim($base, '/').'/subscription';
    }
}
