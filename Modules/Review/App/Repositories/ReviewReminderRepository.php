<?php

declare(strict_types=1);

namespace Modules\Review\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Review\App\Contracts\ReviewReminderRepositoryInterface;
use Modules\Review\App\Enums\ReviewReminderChannel;
use Modules\Review\App\Enums\ReviewReminderStatus;
use Modules\Review\App\Models\ReviewDeliveryRequest;
use Modules\Review\App\Models\ReviewReminderWork;
use Modules\Review\App\Support\ReviewReminderMode;

final class ReviewReminderRepository extends CustomBaseRepository implements ReviewReminderRepositoryInterface
{
    public function model(): string
    {
        return ReviewReminderWork::class;
    }

    public function request(int $tenantId, int $id, bool $lock = false): ReviewDeliveryRequest
    {
        $query = ReviewDeliveryRequest::query()->where('tenant_id', $tenantId)->whereKey($id);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    public function work(int $tenantId, int $id, bool $lock = false): ReviewReminderWork
    {
        $query = ReviewReminderWork::query()->where('tenant_id', $tenantId)->whereKey($id);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    public function channels(int $tenantId, int $requestId, bool $lock = false): Collection
    {
        $query = ReviewReminderWork::query()->where('tenant_id', $tenantId)->where('request_id', $requestId)->orderBy('id');

        return ($lock ? $query->lockForUpdate() : $query)->get();
    }

    public function createChannels(ReviewDeliveryRequest $request): void
    {
        $channels = (int) $request->source_version === ReviewReminderMode::INBOX
            ? [ReviewReminderChannel::IN_APP->value]
            : ReviewReminderChannel::getValues();
        foreach ($channels as $channel) {
            $work = ReviewReminderWork::create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'channel' => $channel,
                'status' => ReviewReminderStatus::PENDING->value, 'available_at' => $request->due_at]);
            if (! $work->exists) {
                throw new \RuntimeException('Review reminder channel creation was rejected.');
            }
        }
    }

    public function listing(int $tenantId, int $perPage): LengthAwarePaginator
    {
        return ReviewDeliveryRequest::query()->where('tenant_id', $tenantId)->with(['channels' => fn ($query) => $query->where('tenant_id', $tenantId)])
            ->orderByDesc('id')->paginate(ApiPagination::limit($perPage));
    }

    public function attempts(int $tenantId, int $requestId, int $perPage): LengthAwarePaginator
    {
        return DB::table('review_reminder_attempts')->where('review_reminder_attempts.tenant_id', $tenantId)->where('review_reminder_attempts.request_id', $requestId)
            ->join('review_reminder_work', function ($join): void {
                $join->on('review_reminder_work.id', '=', 'review_reminder_attempts.work_id')
                    ->on('review_reminder_work.tenant_id', '=', 'review_reminder_attempts.tenant_id')
                    ->on('review_reminder_work.request_id', '=', 'review_reminder_attempts.request_id');
            })->orderByDesc('review_reminder_attempts.id')->paginate(ApiPagination::limit($perPage), ['review_reminder_attempts.*', 'review_reminder_work.channel']);
    }

    public function record(ReviewReminderWork $work, int $action, ?int $outcome = null, ?int $reason = null,
        ?int $actor = null, ?string $operatorReason = null, ?string $error = null): void
    {
        $recorded = DB::table('review_reminder_attempts')->insert(['tenant_id' => $work->tenant_id, 'work_id' => $work->id, 'request_id' => $work->request_id,
            'action' => $action, 'outcome' => $outcome, 'reason' => $reason, 'actor_id' => $actor,
            'operator_reason' => $operatorReason, 'error_class' => $error, 'created_at' => now()]);
        if (! $recorded) {
            throw new \RuntimeException('Review reminder attempt history was not persisted.');
        }
    }

    public function startAttempt(ReviewDeliveryRequest $request, ReviewReminderWork $work): void
    {
        if ((int) $work->request_id !== (int) $request->id || (int) $work->tenant_id !== (int) $request->tenant_id
            || ! $request->increment('attempts') || ! $work->increment('attempts')) {
            throw new \RuntimeException('Review reminder attempt was not persisted.');
        }
    }

    public function updateChannel(ReviewReminderWork $work, array $changes): void
    {
        if (! $work->forceFill($changes)->save()) {
            throw new \RuntimeException('Review reminder channel state was not persisted.');
        }
    }

    public function markSkipped(ReviewReminderWork $work): void
    {
        $request = $this->request((int) $work->tenant_id, (int) $work->request_id, true);
        if (! $request->forceFill(['skipped_at' => now()])->save()) {
            throw new \RuntimeException('Review reminder suppression was not persisted.');
        }
    }

    public function rememberFailure(ReviewDeliveryRequest $request, string $errorClass): void
    {
        if (! $request->forceFill(['last_error_class' => $errorClass])->save()) {
            throw new \RuntimeException('Review reminder failure was not persisted.');
        }
    }
}
