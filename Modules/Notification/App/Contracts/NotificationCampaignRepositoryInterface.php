<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Notification\App\Models\NotificationCampaign;

interface NotificationCampaignRepositoryInterface
{
    public function scoped(?int $tenantId): Builder;

    public function snapshotAudience(NotificationCampaign $campaign, Builder $audience): void;

    public function nextAudienceIds(NotificationCampaign $campaign, int $limit): array;
}
