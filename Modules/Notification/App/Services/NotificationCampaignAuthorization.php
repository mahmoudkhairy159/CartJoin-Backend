<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services;

use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Models\NotificationCampaign as Campaign;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class NotificationCampaignAuthorization
{
    public function __construct(private NotificationMarketingService $marketing) {}

    public function hasActiveSender(Campaign $campaign): bool
    {
        $sender = $campaign->tenant_id === null
            ? Admin::query()->find($campaign->scheduled_by)
            : TenantAdmin::query()->where('tenant_id', $campaign->tenant_id)->eligible()->find($campaign->scheduled_by);
        $permission = (int) $campaign->legacy_immediate === 1 ? 'notifications.send' : 'notification-campaigns.send';
        if (! $sender || ! $sender->is_active || $sender->blocked || ! $sender->hasPermission($permission)) {
            return false;
        }

        return $sender instanceof Admin
            ? ((int) $campaign->audience_mode !== Campaign::ALL || $sender->hasPermission('notifications.broadcast-all'))
            : $this->marketing->enabledFor((int) $campaign->tenant_id);
    }
}
