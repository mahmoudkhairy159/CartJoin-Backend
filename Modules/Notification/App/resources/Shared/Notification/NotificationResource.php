<?php

declare(strict_types=1);

namespace Modules\Notification\App\resources\Shared\Notification;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Support\InboxAction;
use Modules\Notification\App\Support\InboxCategory;

class NotificationResource extends JsonResource
{
    public function toArray($request): array
    {
        $locale = app()->getLocale() ?? 'en';
        $category = InboxCategory::for($this->resource);
        $actionUrl = InboxAction::url($this->resource, $category, $request);
        $readAt = $this->inbox_read_at !== null ? Carbon::parse($this->inbox_read_at) : null;
        $sentAt = $this->is_broadcast
            ? ($this->pivot_sent_at !== null ? Carbon::parse($this->pivot_sent_at) : null)
            : $this->sent_at;

        $data = $this->type === Notification::PRIVATE_BILLING_TYPE
            ? ['type' => Notification::PRIVATE_BILLING_TYPE]
            : Arr::except($this->data ?? [], [
                '_notification_tenant_id', '_original_fcm_tokens', 'action_url', 'attempt', 'delivery_mode',
                'is_broadcast', 'job_id', 'message', 'notification_id', 'notification_user_id', 'preferred_locale',
                'replacements', 'reply_to', 'resend_from_notification_id', 'title', 'to', 'topic_id', 'translations',
                'url', 'user_id', 'user_type',
            ]);
        if ($actionUrl !== null) {
            $data['url'] = $actionUrl;
        }

        return [
            'id' => $this->id,
            'title' => $this->translate($locale)->title ?? $this->title ?? '',
            'message' => $this->translate($locale)->message ?? $this->message ?? '',
            'type' => $this->type,
            'category' => $category,
            'channel' => 'database',
            'status' => 'sent',
            'data' => $data,
            'action_url' => $actionUrl,
            'is_read' => $readAt !== null,
            'read_at' => $readAt,
            'sent_at' => $sentAt,
            'created_at' => $this->created_at?->toISO8601String(),

            'topic' => $this->whenLoaded('topic', function () {
                return [
                    'id' => $this->topic->id,
                    'key' => $this->topic->key,
                    'name' => $this->topic->name,
                ];
            }),
        ];
    }
}
