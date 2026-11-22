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
            ReviewReminderWork::create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'channel' => $channel,
                'status' => ReviewReminderStatus::PENDING->value, 'available_at' => $request->due_at]);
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
        DB::table('review_reminder_attempts')->insert(['tenant_id' => $work->tenant_id, 'work_id' => $work->id, 'request_id' => $work->request_id,
            'action' => $action, 'outcome' => $outcome, 'reason' => $reason, 'actor_id' => $actor,
            'operator_reason' => $operatorReason, 'error_class' => $error, 'created_at' => now()]);
    }
}
