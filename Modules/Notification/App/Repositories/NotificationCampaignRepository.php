<?php

declare(strict_types=1);

namespace Modules\Notification\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Contracts\NotificationCampaignRepositoryInterface;
use Modules\Notification\App\Models\NotificationCampaign;

final class NotificationCampaignRepository extends CustomBaseRepository implements NotificationCampaignRepositoryInterface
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

    public function snapshotAudience(NotificationCampaign $campaign, Builder $audience): void
    {
        DB::table('notification_campaign_audience')->insertUsing(
            ['campaign_id', 'recipient_id'],
            $audience->select([])->selectRaw('? as campaign_id', [$campaign->id])
                ->addSelect($audience->getModel()->getQualifiedKeyName())
                ->toBase(),
        );
    }

    /** @return list<int> */
    public function nextAudienceIds(NotificationCampaign $campaign, int $limit): array
    {
        return DB::table('notification_campaign_audience')->where('campaign_id', $campaign->id)
            ->where('recipient_id', '>', $campaign->audience_cursor)
            ->orderBy('recipient_id')->limit($limit)->pluck('recipient_id')
            ->map(static fn ($id): int => (int) $id)->all();
    }
}
