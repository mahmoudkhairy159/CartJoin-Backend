<?php

declare(strict_types=1);

namespace Modules\Notification\App\resources\Admin\Notification;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Notification\App\Enums\NotificationTarget;
use Modules\Notification\App\Enums\NotificationType;
use Modules\Notification\App\Enums\NotificationUserType;
use Modules\User\App\Models\User;

class NotificationResource extends JsonResource
{
    private bool $includeData = false;

    private ?array $deliverySummary = null;

    public function withDeliverySummary(array $summary): self
    {
        $this->deliverySummary = $summary;

        return $this;
    }

    public function withEditableData(): self
    {
        $this->includeData = true;

        return $this;
    }

    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        // Get current locale or default
        $locale = app()->getLocale() ?? 'en';

        return [
            'id' => $this->id,
            'title' => $this->translate($locale)->title ?? $this->title ?? '',
            'message' => $this->translate($locale)->message ?? $this->message ?? '',
            'type' => ($this->type instanceof NotificationType)
                ? [
                    'value' => $this->type->value,
                    'label' => $this->type->label(),
                ]
                : (is_string($this->type) || is_int($this->type)
                    ? [
                        'value' => $this->type,
                        'label' => NotificationType::tryFrom($this->type)?->label(),
                    ]
                    : null
                ),
            'channel' => $this->channel,
            'status' => $this->status,
            'delivery_summary' => $this->when($this->deliverySummary !== null, $this->deliverySummary),
            'data' => $this->when($this->includeData, function () {
                $stored = $this->resource->getRawOriginal('data');

                return is_string($stored) ? json_decode($stored, flags: JSON_THROW_ON_ERROR) : null;
            }),
            'read_at' => $this->read_at,
            'sent_at' => $this->sent_at,
            'created_at' => $this->created_at?->toISO8601String(),

            'updated_at' => $this->updated_at?->toISO8601String(),
            'is_broadcast' => $this->is_broadcast,
            'target' => $this->target,
            'target_label' => is_numeric($this->target) ? NotificationTarget::tryFrom((int) $this->target)?->label() : null,
            'user_type' => $this->userTypeToEnumValue($this->user_type),

            // Broadcast information
            // The persisted column is stamped on send; the admin index also
            // withCount()s `users`, so a broadcast never reads as 0 recipients.
            'recipients_count' => $this->when($this->is_broadcast, fn () => $this->recipients_count ?? $this->users_count ?? 0),

            // Translations (all locales)
            'translations' => $this->when($this->relationLoaded('translations') || method_exists($this->resource, 'getTranslationsArray'), function () {
                $translations = $this->relationLoaded('translations')
                    ? $this->translations
                    : collect($this->resource->getTranslationsArray() ?? []);

                return $translations->map(function ($translation) {
                    if (is_object($translation)) {
                        return [
                            'locale' => $translation->locale,
                            'title' => $translation->title,
                            'message' => $translation->message,
                        ];
                    }

                    return $translation;
                });
            }),

            // Relationships
            'topic' => $this->whenLoaded('topic', function () {
                return [
                    'id' => $this->topic->id,
                    'key' => $this->topic->key,
                    'name' => $this->topic->name,
                ];
            }),
            'user' => $this->whenLoaded('user', function () {
                $userData = [
                    'id' => $this->user->id,
                    'name' => $this->user->name ?? null,
                    'email' => $this->user->email ?? null,
                    'phone' => $this->user->phone ?? null,
                    'image_url' => $this->user->image_url ?? null,
                    'type' => $this->userTypeToSlug(get_class($this->user)),
                ];

                if ($this->user instanceof User) {
                    $userData['tenant'] = $this->user->tenant ? [
                        'id' => $this->user->tenant->id,
                        'name' => $this->user->tenant->name ?? null,
                    ] : null;
                }

                return $userData;
            }),

            // Broadcast users data
            'users' => $this->when($this->is_broadcast && $this->relationLoaded('users'), function () {
                return $this->users->unique('user_id')->map(function ($notificationUser) {
                    $userData = [
                        'id' => $notificationUser->user_id,
                        'user_type' => $this->userTypeToEnumValue($notificationUser->user_type),
                        'status' => $notificationUser->status,
                        'read_at' => $notificationUser->read_at,
                        'sent_at' => $notificationUser->sent_at,
                    ];

                    // If user relationship is loaded or exists
                    if (($notificationUser->relationLoaded('user') || isset($notificationUser->user)) && $notificationUser->user) {
                        $userData['user'] = [
                            'id' => $notificationUser->user->id,
                            'name' => $notificationUser->user->name ?? null,
                            'image_url' => $notificationUser->user->image_url ?? null,
                            'email' => $notificationUser->user->email ?? null,
                            'phone' => $notificationUser->user->phone ?? null,
                            'type' => $this->userTypeToEnumValue($notificationUser->user_type),
                        ];

                        if ($notificationUser->user_type === User::class && $notificationUser->user instanceof User) {
                            // Try to access tenant relation
                            try {
                                $tenant = null;
                                // First check if relation is explicitly loaded
                                if ($notificationUser->user->tenant !== null) {
                                    $tenant = $notificationUser->user->tenant;
                                }

                                if ($tenant) {
                                    $userData['user']['tenant'] = [
                                        'id' => $tenant->id,
                                        'name' => $tenant->name ?? null,
                                    ];
                                }
                            } catch (\Exception $e) {
                                // Tenant relation doesn't exist or failed to load - skip it
                            }
                        }
                    }

                    return $userData;
                })->values();
            }),
        ];
    }

    /**
     * Map user_type class to NotificationUserType enum value.
     */
    private function userTypeToEnumValue(?string $userType): int
    {
        return (NotificationUserType::fromClass($userType) ?? NotificationUserType::CUSTOMER)->value;
    }

    /**
     * Map user_type class to slug for display.
     */
    private function userTypeToSlug(string $userType): string
    {
        return match (NotificationUserType::fromClass($userType)) {
            NotificationUserType::TENANT_ADMIN => 'tenant_admin',
            NotificationUserType::ADMIN => 'admin',
            NotificationUserType::VENDOR_ADMIN => 'vendor_admin',
            default => 'customer',
        };
    }
}
