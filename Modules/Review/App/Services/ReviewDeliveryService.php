<?php

declare(strict_types=1);

namespace Modules\Review\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Support\PhoneNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Services\CustomerMarketingConsentService;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Review\App\Contracts\ReviewDeliveryInterface;
use Modules\Review\App\Contracts\ReviewDeliveryRepositoryInterface;
use Modules\Review\App\Contracts\ReviewReminderOperationsInterface;
use Modules\Review\App\Contracts\ReviewReminderRepositoryInterface;
use Modules\Review\App\Contracts\ReviewRepositoryInterface;
use Modules\Review\App\Jobs\DeliverReviewReminder;
use Modules\Review\App\Models\ReviewDeliveryRequest;
use Modules\Review\App\Support\ReviewReminderMode;

final class ReviewDeliveryService implements ReviewDeliveryInterface
{
    public function __construct(private ReviewDeliveryRepositoryInterface $repository, private TenantContextInterface $context,
        private ReviewReminderRepositoryInterface $reminders, private ReviewRepositoryInterface $reviews) {}

    public function schedule(int $tenantId, int $orderId, ?CarbonImmutable $occurredAt = null): void
    {
        $this->scoped($tenantId, $orderId, function () use ($tenantId, $orderId, $occurredAt): void {
            DB::transaction(function () use ($tenantId, $orderId, $occurredAt): void {
                $order = $this->repository->lockOrder($tenantId, $orderId);
                $mode = ReviewReminderMode::active();
                if ($this->repository->request($tenantId, $orderId) !== null || $order->status !== OrderStatus::DELIVERED
                    || $this->repository->hasTestDelivery($tenantId, $orderId)
                    || ($mode === ReviewReminderMode::INBOX && ! $this->reviews->inboxInvitationsEnabled($tenantId))
                    || $order->payment_status === PaymentStatus::REFUNDED || $order->isReplacement()) {
                    return;
                }
                $receipt = $this->repository->deliveryReceipt($tenantId, $orderId);
                $baseline = $receipt?->occurred_at ?? $occurredAt ?? CarbonImmutable::now('UTC');
                if ($baseline->isFuture() || ($order->placed_at !== null && $baseline->lt($order->placed_at))) {
                    throw new \DomainException('Invalid review delivery baseline.');
                }
                $due = $baseline->addMinutes(max(4320, (int) config('review.review_request_delay_minutes', 4320)));
                $buyer = $order->user_id === null ? null : $this->repository->owner((int) $order->user_id);
                $phone = $buyer && ! $buyer->is_guest && $buyer->is_active && ! $buyer->blocked && $buyer->phone_verified_at
                    ? PhoneNormalizer::normalizePhone((string) $buyer->phone) : null;
                $request = $this->repository->createPending(['tenant_id' => $tenantId, 'order_id' => $orderId,
                    'source_version' => $mode ?? ReviewReminderMode::TEST, 'baseline_kind' => $receipt?->occurred_at ? 1 : ($occurredAt ? 2 : 3), 'baseline_at' => $baseline,
                    'recipient_user_id' => $order->user_id, 'contact_fingerprint' => $phone ? hash_hmac('sha256', $phone, (string) config('app.key')) : null,
                    'consent_notice_version' => CustomerMarketingConsentService::NOTICE_VERSION, 'due_at' => $due, 'available_at' => $due,
                    'deadline_at' => $due->addDays(7)]);
                $this->reminders->createChannels($request);
                if ($mode !== null) {
                    DB::afterCommit(function () use ($tenantId, $request, $due): void {
                        foreach ($this->reminders->channels($tenantId, (int) $request->id) as $work) {
                            try {
                                DeliverReviewReminder::dispatch($tenantId, (int) $work->id)->delay($due);
                            } catch (\Throwable $error) {
                                report(new \RuntimeException('Review reminder dispatch unavailable: '.$error::class));
                            }
                        }
                    });
                }
            });
        });
    }

    public function deliver(int $tenantId, int $orderId): void
    {
        $this->scoped($tenantId, $orderId, function () use ($tenantId, $orderId): void {
            $mode = ReviewReminderMode::active();
            if ($mode === null) {
                return;
            }
            // Legacy serialized jobs never create/backfill a new recipient or replay old mail.
            $request = DB::transaction(fn () => $this->repository->request($tenantId, $orderId));
            if ($request === null || (int) $request->source_version !== $mode || $request->sent_at !== null || $request->skipped_at !== null) {
                return;
            }
            foreach ($this->reminders->channels($tenantId, (int) $request->id) as $work) {
                app(ReviewReminderOperationsInterface::class)->deliver($tenantId, (int) $work->id);
            }
        });
    }

    private function scoped(int $tenantId, int $orderId, callable $work): void
    {
        if ($this->context->check()) {
            if ($this->context->id() !== $tenantId) {
                throw (new ModelNotFoundException)->setModel(ReviewDeliveryRequest::class);
            }
            $work();

            return;
        }
        $tenant = $this->repository->tenantForOrder($tenantId, $orderId);
        $this->context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, $work);
    }
}
