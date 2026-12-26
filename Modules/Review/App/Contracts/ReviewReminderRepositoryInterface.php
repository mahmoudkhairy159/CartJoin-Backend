<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Review\App\Models\ReviewDeliveryRequest;
use Modules\Review\App\Models\ReviewReminderWork;

interface ReviewReminderRepositoryInterface
{
    public function request(int $tenantId, int $id, bool $lock = false): ReviewDeliveryRequest;

    public function work(int $tenantId, int $id, bool $lock = false): ReviewReminderWork;

    public function channels(int $tenantId, int $requestId, bool $lock = false): Collection;

    public function createChannels(ReviewDeliveryRequest $request): void;

    public function listing(int $tenantId, int $perPage): LengthAwarePaginator;

    public function attempts(int $tenantId, int $requestId, int $perPage): LengthAwarePaginator;

    public function record(ReviewReminderWork $work, int $action, ?int $outcome = null, ?int $reason = null,
        ?int $actor = null, ?string $operatorReason = null, ?string $error = null): void;

    public function startAttempt(ReviewDeliveryRequest $request, ReviewReminderWork $work): void;

    public function updateChannel(ReviewReminderWork $work, array $changes): void;

    public function markSkipped(ReviewReminderWork $work): void;

    public function rememberFailure(ReviewDeliveryRequest $request, string $errorClass): void;
}
