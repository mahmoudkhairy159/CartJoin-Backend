<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Notification\App\Models\NotificationCampaign;

interface NotificationCampaignServiceInterface
{
    public function create(Model $operator, array $input, ?string $requestKey, bool $immediate = false): NotificationCampaign;

    public function preview(Model $operator, array $input): array;

    public function list(Model $operator, int $perPage): LengthAwarePaginator;

    public function find(Model $operator, int $id): NotificationCampaign;

    public function update(Model $operator, int $id, array $input): NotificationCampaign;

    public function schedule(Model $operator, int $id, ?Carbon $when): NotificationCampaign;

    public function cancel(Model $operator, int $id): NotificationCampaign;

    public function overview(NotificationCampaign $campaign): array;
    public function channelAvailability(NotificationCampaign $campaign): array;
    public function scheduleTimezone(NotificationCampaign $campaign): string;

    public function advanceDue(): void;

    public function advanceCampaign(int $id): void;

    public function segments(Model $operator): array;

    public function saveSegment(Model $operator, array $input): array;
}
