<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationCampaign;
use Modules\Tenant\App\Models\Tenant;

interface NotificationCampaignRepositoryInterface
{
    public function scoped(?int $tenantId): Builder;

    public function snapshotAudience(NotificationCampaign $campaign, Builder $audience): void;

    public function nextAudienceIds(NotificationCampaign $campaign, int $limit): array;

    public function audience(NotificationCampaign $campaign, \DateTimeInterface $baseline): Builder;

    public function actorQuery(NotificationCampaign $campaign): Builder;

    public function segmentQuery(?int $tenantId): \Illuminate\Database\Query\Builder;

    public function eachDue(callable $kick): void;

    public function createCampaign(?int $tenantId, ?string $key, array $values): NotificationCampaign;

    public function updateCampaign(NotificationCampaign $campaign, array $values): void;

    public function deliveries(NotificationCampaign $campaign): Builder;

    public function findWork(int $id): ?NotificationCampaign;

    public function tenant(int $tenantId): ?Tenant;

    public function sender(NotificationCampaign $campaign): ?Model;

    public function parentNotice(NotificationCampaign $campaign): Notification;

    public function saveSegment(int $tenantId, int $creatorId, array $input): int;
}
