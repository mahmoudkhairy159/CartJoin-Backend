<?php

declare(strict_types=1);

namespace Modules\Review\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Review\App\Contracts\ReviewDeliveryInterface;
use Modules\Review\App\Contracts\ReviewDeliveryRepositoryInterface;
use Modules\Review\App\Jobs\SendReviewRequestJob;
use Modules\Review\App\Models\ReviewDeliveryRequest;

final class ReviewDeliveryService implements ReviewDeliveryInterface
{
    public function __construct(private ReviewDeliveryRepositoryInterface $repository, private TenantContextInterface $context,
        private NotificationServiceInterface $notifications) {}

    public function schedule(int $tenantId, int $orderId, ?CarbonImmutable $occurredAt = null): void
    {
        $this->scoped($tenantId, $orderId, function () use ($tenantId, $orderId, $occurredAt): void {
            DB::transaction(function () use ($tenantId, $orderId, $occurredAt): void {
                $order = $this->repository->lockOrder($tenantId, $orderId);
                if ($this->repository->request($tenantId, $orderId) !== null || $order->status !== OrderStatus::DELIVERED) {
                    return;
                }
                $receipt = $this->repository->deliveryReceipt($tenantId, $orderId);
                if ($receipt?->is_test) {
                    return;
                }
                // Unknown historical delivery uses a scheduling baseline, never a fabricated physical timestamp.
                $baseline = $receipt?->occurred_at ?? $occurredAt ?? CarbonImmutable::now('UTC');
                if ($baseline->isFuture() || ($order->placed_at !== null && $baseline->lt($order->placed_at))) {
                    throw new \DomainException('Invalid review delivery baseline.');
                }
                $due = $baseline->addMinutes(max(60 * 24 * 3, (int) config('review.review_request_delay_minutes', 60 * 24 * 3)));
                $this->repository->createPending(['tenant_id' => $tenantId, 'order_id' => $orderId, 'due_at' => $due, 'available_at' => $due]);
                DB::afterCommit(function () use ($order, $due): void {
                    try {
                        SendReviewRequestJob::dispatch($order)->delay($due);
                    } catch (\Throwable $e) {
                        Log::warning('Review reminder retained for reconciliation.', ['error_class' => $e::class]);
                    }
                });
            });
        });
    }

    public function deliver(int $tenantId, int $orderId): void
    {
        $this->scoped($tenantId, $orderId, function () use ($tenantId, $orderId): void {
            // Old serialized jobs enter here too; scheduling is durable and does not send early.
            $this->schedule($tenantId, $orderId);
            try {
                DB::transaction(function () use ($tenantId, $orderId): void {
                    $order = $this->repository->lockOrder($tenantId, $orderId);
                    $request = $this->repository->request($tenantId, $orderId);
                    if ($request === null || $request->sent_at !== null || $request->skipped_at !== null
                        || $request->attempts >= 5 || $request->due_at->isFuture() || $request->available_at->isFuture()) {
                        return;
                    }
                    $buyer = $this->repository->buyer($order);
                    $items = $this->repository->unreviewed($order);
                    if ($order->status !== OrderStatus::DELIVERED || $this->repository->deliveryReceipt($tenantId, $orderId)?->is_test
                        || $buyer === null || $items->isEmpty()) {
                        $request->update(['skipped_at' => now()]);

                        return;
                    }
                    $locale = app()->getLocale();
                    try {
                        app()->setLocale(in_array($buyer->preferable_language, ['en', 'ar'], true) ? $buyer->preferable_language : 'en');
                        $this->notifications->sendToUser($buyer, trans('review::app.notifications.review-request-title'),
                            trans('review::app.notifications.review-request-message', ['count' => $items->count(),
                                'products' => $items->pluck('product_name')->take(3)->implode(', ')]), ['email', 'database'],
                            ['_notification_tenant_id' => $tenantId, 'tenant_id' => $tenantId, 'order_id' => $orderId]);
                    } finally {
                        app()->setLocale($locale);
                    }
                    // Notification rows and this acknowledgement commit together. External delivery is queued by Notification.
                    $request->update(['sent_at' => now(), 'last_error_class' => null]);
                });
            } catch (\Throwable $e) {
                DB::transaction(function () use ($tenantId, $orderId, $e): void {
                    $this->repository->lockOrder($tenantId, $orderId);
                    $request = $this->repository->request($tenantId, $orderId);
                    if ($request === null || $request->sent_at !== null || $request->skipped_at !== null) {
                        return;
                    }
                    $attempts = $request->attempts + 1;
                    $request->update(['attempts' => $attempts, 'last_error_class' => substr($e::class, 0, 180),
                        'available_at' => now()->addMinutes(min(60, 2 ** $attempts))]);
                });
                Log::warning('Review reminder requires retry or attention.', ['error_class' => $e::class]);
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
