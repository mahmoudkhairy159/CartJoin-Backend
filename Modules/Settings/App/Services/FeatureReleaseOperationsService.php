<?php

declare(strict_types=1);

namespace Modules\Settings\App\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Settings\App\Contracts\FeatureReleaseOperationsInterface;
use Modules\Settings\App\Contracts\FeatureReleaseOperationsRepositoryInterface;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;
use Modules\Settings\App\Contracts\StorefrontEarlyAccessInterface;
use Modules\Settings\App\Jobs\DeliverFeatureReleaseNoticeJob;
use Modules\Settings\App\Models\FeatureReleaseNotice;
use Modules\Settings\App\Support\FlashSaleRelease;
use Modules\Settings\App\Support\ReleaseGateRegistry;
use Throwable;

final readonly class FeatureReleaseOperationsService implements FeatureReleaseOperationsInterface
{
    public function __construct(
        private FeatureReleaseServiceInterface $releases,
        private FeatureReleaseOperationsRepositoryInterface $repository,
        private SettingRevisions $revisions,
        private StorefrontEarlyAccessInterface $earlyAccess,
        private NotificationServiceInterface $notifications,
        private AuditLogServiceInterface $audit,
    ) {}

    public function health(string $key): array
    {
        $detail = $this->releases->detail($key);
        $rollout = $detail['rollout'] ?? null;
        $nextStage = in_array($rollout['status'] ?? null, ['scheduled', 'rolling_out'], true)
            ? ($rollout['next_stage_at'] ?? null) : null;
        $expiry = $detail['expires_at'];
        $notice = $this->repository->noticeForRevision($key, $detail['revision']);
        $counts = $key === FlashSaleRelease::KEY ? $this->repository->checkoutCounts() : [
            'quote_conflicts_24h' => null, 'reservation_rejections_24h' => null,
        ];

        return $counts + [
            'revision' => $detail['revision'],
            'next_stage_at' => $nextStage,
            'schedule_lag_seconds' => $nextStage === null ? null : max(0, now()->getTimestamp() - Date::parse($nextStage)->getTimestamp()),
            'expires_at' => $expiry,
            'expiry_warning' => $detail['enabled'] && $expiry !== null && Date::parse($expiry)->lte(now()->addDay()),
            'policy_available' => $detail['policy_available'],
            'completed' => (bool) $detail['completed'],
            'notice' => $notice === null ? null : $this->noticeStatus($notice),
        ];
    }

    public function queueNotice(string $key, int $revision, int $actorId, array $copy): array
    {
        return DB::transaction(function () use ($key, $revision, $actorId, $copy): array {
            $this->revisions->lock(FeatureReleaseService::revisionGroup($key), null, $revision);
            $release = $this->releases->detail($key);
            abort_unless($release['completed'] && $release['enabled'], 409);
            $tenants = FlashSaleRelease::sortedTenantIds($copy['tenant_ids']);

            foreach ($tenants as $tenantId) {
                if (! $this->recipientEligible($release, $tenantId)) {
                    throw ValidationException::withMessages(['tenant_ids' => __('settings::release_operations.ineligible')]);
                }
            }

            $translations = [];
            foreach (['en', 'ar'] as $locale) {
                $translations[$locale] = ['title' => $copy['title'][$locale], 'message' => $copy['body'][$locale]];
            }

            $notice = $this->repository->noticeForRevision($key, $revision);
            if ($notice === null) {
                $notice = $this->repository->createNotice([
                    'release_key' => $key,
                    'revision' => $revision,
                    'tenant_ids' => $tenants,
                    'translations' => $translations,
                    'created_by' => $actorId,
                ]);
                $this->audit->recordTransactional(null, 'settings.release-notice.queued', $notice, [
                    'release_key' => $key,
                    'revision' => $revision,
                    'tenant_ids' => $tenants,
                ], auth('admin-api')->user());
            } elseif ($notice->tenant_ids !== $tenants || Arr::sortRecursive($notice->translations) !== Arr::sortRecursive($translations)) {
                abort(409, __('settings::release_operations.already_queued'));
            }

            if ($notice->delivered_at === null && $notice->cancelled_at === null) {
                DeliverFeatureReleaseNoticeJob::dispatch($notice->id)->afterCommit();
            }

            return $this->noticeStatus($notice);
        }, 3);
    }

    public function deliverNotice(int $noticeId): void
    {
        $pending = $this->repository->notice($noticeId);
        if ($pending === null) {
            return;
        }

        DB::transaction(function () use ($pending): void {
            $head = $this->revisions->lock(FeatureReleaseService::revisionGroup($pending->release_key), null, null);
            $notice = $this->repository->notice($pending->id, lock: true);
            if ($notice === null || $notice->delivered_at !== null || $notice->cancelled_at !== null) {
                return;
            }
            if ((int) $head->revision !== $notice->revision) {
                $notice->update(['cancelled_at' => now()]);

                return;
            }

            $release = $this->releases->detail($notice->release_key);
            $copy = $notice->translations;
            $count = 0;
            foreach ($notice->tenant_ids as $tenantId) {
                if (! $release['completed'] || ! $this->recipientEligible($release, $tenantId)) {
                    continue;
                }
                foreach ($this->repository->owners($tenantId) as $recipient) {
                    $this->notifications->storeFeatureReleaseInbox($tenantId, (int) $recipient->id, $notice->id, $copy);
                    $count++;
                }
            }
            $notice->update([$count === 0 ? 'cancelled_at' : 'delivered_at' => now(), 'recipient_count' => $count]);
        }, 3);
    }

    public function recoverPendingNotices(): void
    {
        foreach ($this->repository->pendingNoticeIds() as $id) {
            DeliverFeatureReleaseNoticeJob::dispatch((int) $id);
        }
        $this->repository->pruneCounts();
        foreach (ReleaseGateRegistry::keys() as $key) {
            try {
                $health = $this->health($key);
                $signals = [
                    'policy-unavailable' => ! $health['policy_available'],
                    'overdue-stage' => ($health['schedule_lag_seconds'] ?? 0) >= 120,
                    'expiry-within-24h' => $health['expiry_warning'],
                ];
                foreach ($signals as $signal => $triggered) {
                    if ($triggered && Cache::add("release-health:{$key}:{$health['revision']}:{$signal}", 1, 3600)) {
                        Log::warning('Feature release needs attention', ['release' => $key, 'signal' => $signal] + $health);
                    }
                }
            } catch (Throwable $error) {
                report($error);
            }
        }
    }

    public function recordFlashCheckoutConflict(bool $reservationRejected): void
    {
        try {
            $this->repository->recordConflict($reservationRejected);
        } catch (Throwable $error) {
            report($error);
        }
    }

    private function recipientEligible(array $release, int $tenantId): bool
    {
        return $release['key'] === StorefrontEarlyAccessService::CATALOG_QUICK_FILTERS
            ? $this->earlyAccess->offered($tenantId)
            : $this->releases->allowsGate($release['gate_keys'][0], $tenantId);
    }

    private function noticeStatus(FeatureReleaseNotice $notice): array
    {
        return [
            'status' => match (true) {
                $notice->delivered_at !== null => 'delivered',
                $notice->cancelled_at !== null => 'cancelled',
                default => 'queued',
            },
            'recipient_count' => $notice->recipient_count,
        ];
    }
}
