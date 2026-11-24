<?php

declare(strict_types=1);

namespace Modules\Notification\App\resources\Shared\Notification;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Models\Notification;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;

class NotificationResource extends JsonResource
{
    public function toArray($request): array
    {
        $locale = app()->getLocale() ?? 'en';
        $pivotReadAt = $this->pivot_read_at
            ? Carbon::parse($this->pivot_read_at)
            : null;

        $readAt = $this->read_at ?? $pivotReadAt;

        return [
            'id' => $this->id,
            'title' => $this->translate($locale)->title ?? $this->title ?? '',
            'message' => $this->translate($locale)->message ?? $this->message ?? '',
            'type' => $this->type,
            'channel' => $this->channel,
            'status' => $this->status,
            'data' => $this->type === Notification::PRIVATE_BILLING_TYPE
                ? ['type' => Notification::PRIVATE_BILLING_TYPE, 'url' => '/subscription']
                : ($this->data ?? []),
            'action_url' => $this->when(
                in_array($this->type, [Notification::PRIVATE_ORDER_DRAFT_TYPE, Notification::PRIVATE_REVIEW_INVITATION_TYPE, Notification::PRIVATE_SUPPORT_TYPE], true),
                fn () => match ($this->type) {
                    Notification::PRIVATE_REVIEW_INVITATION_TYPE => '/account/reviews',
                    Notification::PRIVATE_SUPPORT_TYPE => $this->supportTicketUrl(),
                    default => $this->data['url'] ?? null,
                },
            ),
            'is_read' => $readAt !== null,
            'read_at' => $readAt,
            'sent_at' => $this->sent_at,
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

    private function supportTicketUrl(): ?string
    {
        $id = (int) ($this->data['support_ticket_id'] ?? 0);
        if ($id < 1) {
            return null;
        }

        return match ($this->user_type) {
            User::class => '/account/support?ticket='.$id,
            Admin::class, TenantAdmin::class => '/support-tickets/'.$id,
            default => null,
        };
    }
}
