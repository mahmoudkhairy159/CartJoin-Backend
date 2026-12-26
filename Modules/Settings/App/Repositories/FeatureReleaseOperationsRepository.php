<?php

declare(strict_types=1);

namespace Modules\Settings\App\Repositories;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Settings\App\Contracts\FeatureReleaseOperationsRepositoryInterface;
use Modules\Settings\App\Models\FeatureReleaseNotice;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final class FeatureReleaseOperationsRepository extends CustomBaseRepository implements FeatureReleaseOperationsRepositoryInterface
{
    public function model(): string
    {
        return FeatureReleaseNotice::class;
    }

    public function noticeForRevision(string $key, int $revision): ?FeatureReleaseNotice
    {
        return $this->model->newQuery()->useWritePdo()->where('release_key', $key)->where('revision', $revision)->first();
    }

    public function notice(int $id, bool $lock = false): ?FeatureReleaseNotice
    {
        return $this->model->newQuery()->useWritePdo()->when($lock, fn ($query) => $query->lockForUpdate())->find($id);
    }

    public function createNotice(array $data): FeatureReleaseNotice
    {
        $notice = new FeatureReleaseNotice($data);
        if (! $notice->save()) {
            throw new \RuntimeException('Release notice was not saved.');
        }

        return $notice;
    }

    public function finishNotice(FeatureReleaseNotice $notice, int $recipientCount): void
    {
        if (! $notice->update([
            $recipientCount === 0 ? 'cancelled_at' : 'delivered_at' => now(),
            'recipient_count' => $recipientCount,
        ])) {
            throw new \RuntimeException('Release notice status was not saved.');
        }
    }

    public function pendingNoticeIds(): array
    {
        return $this->model->newQuery()->useWritePdo()->whereNull('delivered_at')->whereNull('cancelled_at')
            ->where('created_at', '<=', now()->subMinutes(2))->orderBy('id')->limit(100)->pluck('id')->all();
    }

    public function owners(int $tenantId): LazyCollection
    {
        return TenantAdmin::query()->useWritePdo()->where('tenant_id', $tenantId)->eligible()
            ->where('is_owner', 1)->orderBy('id')->cursor();
    }

    public function checkoutCounts(): array
    {
        $row = DB::table('feature_release_health_counts')->useWritePdo()
            ->where('hour', '>=', now('UTC')->subHours(23)->startOfHour()->toDateTimeString())
            ->selectRaw('SUM(quote_conflicts) AS quote_conflicts, SUM(reservation_rejections) AS reservation_rejections')->first();

        return [
            'quote_conflicts_24h' => (int) $row?->quote_conflicts,
            'reservation_rejections_24h' => (int) $row?->reservation_rejections,
        ];
    }

    public function recordConflict(bool $reservationRejected): void
    {
        $hour = now('UTC')->startOfHour()->toDateTimeString();

        DB::transaction(function () use ($hour, $reservationRejected): void {
            $counts = DB::table('feature_release_health_counts');
            $counts->insertOrIgnore(['hour' => $hour]);
            $counts->where('hour', $hour)->incrementEach([
                'quote_conflicts' => 1,
                'reservation_rejections' => (int) $reservationRejected,
            ]);
        }, 3);
    }

    public function pruneCounts(): void
    {
        DB::table('feature_release_health_counts')->where('hour', '<', now('UTC')->subDays(30)->toDateTimeString())->delete();
    }
}
