<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Notification\App\Models\NotificationCampaign as Campaign;

final class NotificationCampaignResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'status' => $this->status->label(),
            'purpose' => (int) $this->purpose === Campaign::OFFERS ? 'offers' : 'operational',
            'audience_mode' => match ((int) $this->audience_mode) {
                Campaign::ALL => 'all',
                Campaign::SEGMENT => 'segment',
                default => 'selected',
            },
            'user_type' => (int) $this->user_type,
            'user_ids' => $this->user_ids,
            'segment' => $this->segment,
            'type' => $this->notification_type,
            'channels' => $this->channels,
            'translations' => $this->copy,
            'action_url' => $this->data['url'] ?? null,
            'recipients_count' => (int) $this->recipient_count,
            'notification_id' => $this->system_notification_id,
            'scheduled_at' => $this->scheduled_at?->utc()->toIso8601String(),
            'started_at' => $this->started_at?->utc()->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->utc()->toIso8601String(),
            'completed_at' => $this->completed_at?->utc()->toIso8601String(),
            'created_at' => $this->created_at?->utc()->toIso8601String(),
        ];
    }
}
