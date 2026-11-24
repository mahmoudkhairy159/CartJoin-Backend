<?php

declare(strict_types=1);

namespace Modules\Notification\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Models\NotificationCampaign;

final class NotificationCampaignRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return NotificationCampaign::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function scoped(?int $tenantId): Builder
    {
        return NotificationCampaign::query()->where('tenant_id', $tenantId);
    }
}
