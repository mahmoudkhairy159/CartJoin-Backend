<?php

declare(strict_types=1);

namespace Modules\Review\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PhoneNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Contracts\CustomerMarketingConsentInterface;
use Modules\Notification\App\Contracts\ReviewReminderTransportInterface;
use Modules\Notification\App\Services\CustomerMarketingConsentService;
use Modules\Notification\App\Services\Transports\ReviewReminderInbox;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Review\App\Contracts\ReviewDeliveryRepositoryInterface;
use Modules\Review\App\Contracts\ReviewReminderOperationsInterface;
use Modules\Review\App\Contracts\ReviewReminderRepositoryInterface;
use Modules\Review\App\Contracts\ReviewRepositoryInterface;
use Modules\Review\App\Enums\ReviewReminderChannel as Channel;
use Modules\Review\App\Enums\ReviewReminderReason as Reason;
use Modules\Review\App\Enums\ReviewReminderStatus as Status;
use Modules\Review\App\Jobs\DeliverReviewReminder;
use Modules\Review\App\Models\ReviewDeliveryRequest;
use Modules\Review\App\Models\ReviewReminderWork;
use Modules\Review\App\Support\ReviewReminderMode;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;

final class ReviewReminderOperationsService implements ReviewReminderOperationsInterface
{
    use DetectsConcurrencyErrors;

    public function __construct(private readonly ReviewReminderRepositoryInterface $repository, private readonly ReviewDeliveryRepositoryInterface $orders,
        private readonly TenantContextInterface $context, private readonly CustomerMarketingConsentInterface $consent,
        private readonly ReviewReminderTransportInterface $transport, private readonly FeaturePolicyServiceInterface $features,
        private readonly ReviewReminderInbox $inbox, private readonly ReviewRepositoryInterface $reviews) {}

    private function scoped(int $tenantId): void
    {
        abort_unless($tenantId > 0 && $this->context->id() === $tenantId, 404);
    }

    private function enabled(): bool
    {
        return ReviewReminderMode::active() !== null;
    }

    public function deliver(int $tenantId, int $workId): void
    {
        $this->scoped($tenantId);
        if (! $this->enabled()) {
            return;
        }
        $snapshot = $this->repository->work($tenantId, $workId);
        $requestSnapshot = $this->repository->request($tenantId, (int) $snapshot->request_id);
        DB::transaction(function () use ($tenantId, $workId, $requestSnapshot): void {
            // Canonical store -> order -> frozen global customer -> request/work.
            $order = $this->orders->lockOrder($tenantId, (int) $requestSnapshot->order_id);
            $buyer = $requestSnapshot->recipient_user_id ? $this->orders->owner((int) $requestSnapshot->recipient_user_id) : null;
            $request = $this->repository->request($tenantId, (int) $requestSnapshot->id, true);
            $work = $this->repository->work($tenantId, $workId, true);
            if ((int) $request->source_version !== ReviewReminderMode::active() || $request->sent_at !== null || $request->skipped_at !== null
                || ! in_array((int) $work->status, [Status::PENDING->value, Status::RETRY->value], true)
                || $request->due_at->isFuture()) {
                return;
            }
            if (! $request->deadline_at || $request->deadline_at->lessThanOrEqualTo(now())) {
                $this->finish($work, Status::EXPIRED, Reason::DEADLINE);

                return;
            }
            if ($work->available_at->isFuture()) {
                return;
            }
            if ((int) $request->attempts >= 5) {
                $this->finish($work, Status::ATTENTION, Reason::ATTEMPT_FAILED);

                return;
            }
            $this->repository->startAttempt($request, $work);
            try {
                $reason = $this->suppression($tenantId, $request, $work, $order, $buyer);
                if ($reason !== null) {
                    DB::transaction(function () use ($work, $reason): void {
                        $this->finish($work, Status::SUPPRESSED, $reason);
                        $this->repository->record($work, 1, Status::SUPPRESSED->value, $reason->value);
                    });

                    return;
                }
                $inbox = (int) $request->source_version === ReviewReminderMode::INBOX;
                if (! $inbox && ! $this->transport->available()) {
                    throw new \RuntimeException('Guarded test transport unavailable.');
                }
                $products = $inbox ? collect() : $this->orders->unreviewed($order);
                $language = in_array($buyer->preferable_language, ['en', 'ar'], true) ? $buyer->preferable_language : 'en';
                $key = hash('sha256', 'review-reminder/v2/'.$tenantId.'/'.$request->id.'/'.$work->channel);
                DB::transaction(function () use ($tenantId, $work, $request, $buyer, $order, $products, $language, $key, $inbox): void {
                    if ($inbox) {
                        $this->inbox->accept($tenantId, (int) $buyer->id, $language,
                            trans('review::app.invitation.title', [], $language),
                            trans('review::app.invitation.message', [], $language));
                        $accepted = true;
                        $state = Status::IN_APP_AVAILABLE;
                        $time = 'in_app_available_at';
                    } elseif ((int) $work->channel === Channel::IN_APP->value) {
                        $accepted = $this->transport->acceptInbox($tenantId, (int) $buyer->id, $key,
                            trans('review::app.notifications.review-request-title', [], $language),
                            trans('review::app.notifications.review-request-message', ['count' => $products->count(), 'products' => $products->pluck('product_name')->take(3)->implode(', ')], $language),
                            ['order_id' => $order->id, 'review_request_id' => $request->id, '_notification_tenant_id' => $tenantId, 'language' => $language]);
                        $state = Status::IN_APP_AVAILABLE;
                        $time = 'in_app_available_at';
                    } else {
                        $accepted = $this->transport->acceptSmsTest($tenantId, $key, PhoneNormalizer::normalizePhone((string) $buyer->phone), $language, $products->count());
                        $state = Status::ACCEPTED_TEST;
                        $time = 'accepted_test_at';
                    }
                    if (! $accepted) {
                        throw new \RuntimeException('Guarded acceptance refused.');
                    }
                    $this->repository->updateChannel($work, ['status' => $state->value, 'reason' => null, $time => now()]);
                    $this->repository->record($work, 1, $state->value);
                });
            } catch (\Throwable $error) {
                if ($this->causedByConcurrencyError($error)) {
                    throw $error;
                }
                $work = $this->repository->work($tenantId, $workId, true);
                $this->repository->updateChannel($work, [
                    'status' => (int) $request->attempts >= 5 ? Status::ATTENTION->value : Status::RETRY->value,
                    'reason' => Reason::ATTEMPT_FAILED->value,
                    'available_at' => now()->addMinutes(min(60, 2 ** (int) $request->attempts)),
                ]);
                $this->repository->rememberFailure($request, substr($error::class, 0, 180));
                $this->repository->record($work, 1, (int) $work->status, (int) $work->reason, error: substr($error::class, 0, 180));
            }
        }, 3);
    }

    private function suppression(int $tenantId, ReviewDeliveryRequest $request, ReviewReminderWork $work, $order, $buyer): ?Reason
    {
        if (! $this->context->tenant() || (int) $this->context->tenant()->is_active !== 1) {
            return Reason::STORE_INACTIVE;
        }
        // Re-read the locked store row, rather than trusting an earlier context snapshot.
        if (! $this->orders->tenantActive($tenantId)) {
            return Reason::STORE_INACTIVE;
        }
        if ($this->orders->hasTestDelivery($tenantId, (int) $order->id)) {
            return Reason::TEST_SOURCE;
        }
        if ($order->status !== OrderStatus::DELIVERED || $order->payment_status === PaymentStatus::REFUNDED || $order->isReplacement()) {
            return Reason::ORDER_NOT_DELIVERED;
        }
        if ((int) $order->user_id !== (int) $request->recipient_user_id) {
            return Reason::RECIPIENT_CHANGED;
        }
        if (! $buyer || ! $buyer->is_active || $buyer->blocked || $buyer->is_guest || $buyer->deleted_by_user_at !== null) {
            return Reason::ACCOUNT_INELIGIBLE;
        }
        if (! $this->orders->related($tenantId, (int) $buyer->id)) {
            return Reason::RELATIONSHIP_INELIGIBLE;
        }
        $policy = collect($this->features->customerAccess($tenantId, (int) $buyer->id))->firstWhere('key', 'customer.reviews.create');
        if (! $policy || ! $policy['available']) {
            return Reason::FEATURE_DISABLED;
        }
        if ($this->orders->unreviewed($order)->isEmpty()) {
            return Reason::ALREADY_REVIEWED;
        }
        if ((int) $request->source_version === ReviewReminderMode::INBOX) {
            if ((int) $work->channel !== Channel::IN_APP->value || ! $this->reviews->inboxInvitationsEnabled($tenantId)) {
                return Reason::DISABLED;
            }
            if ($request->consent_notice_version !== CustomerMarketingConsentService::NOTICE_VERSION) {
                return Reason::NOTICE_CHANGED;
            }

            return $this->consent->allows($tenantId, (int) $buyer->id, 'purchase_feedback', 'in_app')
                ? null : Reason::CONSENT_MISSING;
        }
        if ((int) $work->channel === Channel::SMS_TEST->value) {
            if ($request->consent_notice_version !== CustomerMarketingConsentService::NOTICE_VERSION) {
                return Reason::NOTICE_CHANGED;
            }
            if (! $this->consent->allows($tenantId, (int) $buyer->id, 'purchase_feedback', 'sms')) {
                return Reason::CONSENT_MISSING;
            }
            $phone = PhoneNormalizer::normalizePhone((string) $buyer->phone);
            if (! $buyer->phone_verified_at || ! $phone) {
                return Reason::CONTACT_UNVERIFIED;
            }
            if (! $request->contact_fingerprint || ! hash_equals($request->contact_fingerprint, hash_hmac('sha256', $phone, (string) config('app.key')))) {
                return Reason::CONTACT_CHANGED;
            }
        }

        return null;
    }

    private function finish(ReviewReminderWork $work, Status $status, Reason $reason): void
    {
        $this->repository->updateChannel($work, ['status' => $status->value, 'reason' => $reason->value]);
        $siblings = $this->repository->channels((int) $work->tenant_id, (int) $work->request_id);
        if ($siblings->isNotEmpty() && $siblings->every(fn ($row) => (int) $row->status === Status::SUPPRESSED->value)) {
            $this->repository->markSkipped($work);
        }
    }

    public function listing(int $tenantId, int $perPage = 20): LengthAwarePaginator
    {
        $this->scoped($tenantId);

        $mode = $this->retryMode($tenantId);

        return $this->repository->listing($tenantId, max(1, min(100, $perPage)))->through(fn ($row) => $this->present($row, $mode));
    }

    public function assertVisible(int $tenantId, int $requestId): void
    {
        $this->scoped($tenantId);
        $this->repository->request($tenantId, $requestId);
    }

    public function detail(int $tenantId, int $requestId, int $perPage = 20): array
    {
        $this->scoped($tenantId);
        $row = $this->repository->request($tenantId, $requestId);
        $attempts = $this->repository->attempts($tenantId, $requestId, max(1, min(100, $perPage)));
        $items = $attempts->getCollection()->map(fn ($attempt) => ['id' => $attempt->id, 'attempted_at' => CarbonImmutable::parse($attempt->created_at, 'UTC')->toIso8601String(),
            'channel' => Channel::from((int) $attempt->channel)->label(),
            'outcome' => (int) $attempt->action === 2 ? 'retry_requested' : (match ((int) $attempt->outcome) {
                2 => 'in_app_available', 3 => 'accepted_test', 4 => 'suppressed', default => 'failed',
            }), 'reason' => $attempt->reason ? Reason::from((int) $attempt->reason)->label() : null])->all();
        $work = $this->present($row, $this->retryMode($tenantId));

        return ['work' => $work, 'channels' => $work['channels'], 'attempts' => ['items' => $items,
            'current_page' => $attempts->currentPage(), 'last_page' => $attempts->lastPage(), 'total' => $attempts->total()]];
    }

    private function present(ReviewDeliveryRequest $request, ?int $retryMode): array
    {
        $channels = ($request->relationLoaded('channels') ? $request->channels : $this->repository->channels((int) $request->tenant_id, (int) $request->id));
        $legacy = ! in_array((int) $request->source_version, [ReviewReminderMode::TEST, ReviewReminderMode::INBOX], true)
            || $request->sent_at !== null;
        $retry = $channels->contains(fn ($channel) => (int) $channel->status === Status::RETRY->value);
        $active = $channels->contains(fn ($channel) => in_array((int) $channel->status, [1, 5], true));
        $status = $legacy ? ($request->sent_at ? 'legacy_transport_unknown' : 'legacy_pending_unknown')
            : ((int) $request->attempts >= 5 && $active || $channels->contains('status', 6) ? 'attention'
                : ($retry ? 'retry' : ($channels->contains('status', 1) ? 'pending'
                    : ($channels->every(fn ($channel) => (int) $channel->status === 7) ? 'expired'
                        : ($channels->every(fn ($channel) => (int) $channel->status === 4) ? 'suppressed' : 'completed')))));
        if (! $legacy && $active && $request->deadline_at?->lessThanOrEqualTo(now())) {
            $status = 'expired';
        }
        $retryable = ! $legacy && (int) $request->source_version === $retryMode
            && $retry && (int) $request->attempts < 5 && $request->deadline_at?->isFuture();
        $reason = $channels->first(fn ($channel) => (int) $channel->status === 5)?->reason ?? $channels->firstWhere('reason', '!=', null)?->reason;

        return ['id' => $request->id, 'order_reference' => $request->order_id, 'status' => $status,
            'reason' => $reason ? Reason::from((int) $reason)->label() : null, 'attempts' => $request->attempts, 'maximum_attempts' => 5,
            'due_at' => $request->due_at?->toIso8601String(), 'available_at' => $channels->whereIn('status', [1, 5])->min('available_at')?->toIso8601String() ?? $request->available_at?->toIso8601String(),
            'deadline_at' => $request->deadline_at?->toIso8601String(), 'accepted_test_at' => $channels->firstWhere('accepted_test_at', '!=', null)?->accepted_test_at?->toIso8601String(),
            'in_app_available_at' => $channels->firstWhere('in_app_available_at', '!=', null)?->in_app_available_at?->toIso8601String(),
            'can_retry' => (bool) $retryable, 'legacy_transport_unknown' => $legacy && $request->sent_at !== null,
            'channels' => $channels->map(fn ($channel) => ['channel' => Channel::from((int) $channel->channel)->label(), 'status' => Status::from((int) $channel->status)->label(),
                'reason' => $channel->reason ? Reason::from((int) $channel->reason)->label() : null, 'attempts' => $channel->attempts,
                'available_at' => $channel->available_at?->toIso8601String(), 'accepted_test_at' => $channel->accepted_test_at?->toIso8601String(),
                'in_app_available_at' => $channel->in_app_available_at?->toIso8601String()])->all()];
    }

    public function retry(int $tenantId, int $requestId, int $actorId, string $reason): void
    {
        $this->scoped($tenantId);
        abort_unless(mb_strlen(trim($reason)) >= 3 && mb_strlen($reason) <= 500, 422);
        $snapshot = $this->repository->request($tenantId, $requestId);
        $ids = DB::transaction(function () use ($tenantId, $requestId, $actorId, $reason, $snapshot): array {
            $this->orders->lockOrder($tenantId, (int) $snapshot->order_id);
            $request = $this->repository->request($tenantId, $requestId, true);
            abort_unless((int) $request->source_version === $this->retryMode($tenantId) && $request->sent_at === null && $request->skipped_at === null
                && (int) $request->attempts < 5 && $request->deadline_at?->isFuture(), 409);
            $retryable = $this->repository->channels($tenantId, $requestId, true)->where('status', Status::RETRY->value);
            abort_if($retryable->isEmpty(), 409);
            foreach ($retryable as $work) {
                $this->repository->record($work, 2, actor: $actorId, operatorReason: trim($reason));
                $this->repository->updateChannel($work, ['available_at' => now()]);
            }

            return $retryable->modelKeys();
        });
        foreach ($ids as $id) {
            try {
                DeliverReviewReminder::dispatch($tenantId, (int) $id);
            } catch (\Throwable $error) {
                report(new \RuntimeException('Review retry dispatch unavailable: '.$error::class));
            }
        }
    }

    private function retryMode(int $tenantId): ?int
    {
        $mode = ReviewReminderMode::active();

        return $mode === ReviewReminderMode::INBOX && ! $this->reviews->inboxInvitationsEnabled($tenantId) ? null : $mode;
    }
}
