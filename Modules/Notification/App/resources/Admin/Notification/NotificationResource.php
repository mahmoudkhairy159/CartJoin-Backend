<?php

namespace Modules\Notification\App\resources\Admin\Notification;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Admin\App\Models\Admin;
use Modules\Driver\App\Models\Driver;
use Modules\Notification\App\Enums\NotificationTarget;
use Modules\Notification\App\Enums\NotificationType;
use Modules\Notification\App\Enums\NotificationUserType;
use Modules\Tenant\App\Models\TenantAdmin;
use Modules\User\App\Models\User;

class NotificationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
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
            // 'data' => $this->data,
            'read_at' => $this->read_at,
            'sent_at' => $this->sent_at,
            'created_at' => $this->created_at?->toISO8601String(),

            'updated_at' => $this->updated_at?->toISO8601String(),
            'is_broadcast' => $this->is_broadcast,
            'target' => $this->target,
            'target_label' => $this->target ? NotificationTarget::from($this->target)->label() : null,
            'user_type' => $this->userTypeToEnumValue($this->user_type),

            // Trip type (if available in notification data)
            'trip_type' => $this->when(isset($this->data['trip_type']), function () {
                return $this->data['trip_type'];
            }),

            // Broadcast information
            'recipients_count' => $this->when($this->is_broadcast, $this->recipients_count ?? 0),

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

                // If user is Driver, include vehicle data (only if loaded)
                if ($this->user instanceof Driver) {
                    $userData['vehicle'] = $this->user->vehicle ? [
                        'id' => $this->user->vehicle->id,
                        'brand' => [
                            'id' => $this->user->vehicle->vehicle_brand_id,
                            'title' => $this->user->vehicle->vehicleBrand->title ?? '',
                        ],
                        'model' => [
                            'id' => $this->user->vehicle->vehicle_model_id,
                            'title' => $this->user->vehicle->vehicleModel->title ?? '',
                        ],
                        'type' => [
                            'id' => $this->user->vehicle->vehicle_model_type_id,
                            'title' => $this->user->vehicle->vehicleModelType->title ?? '',
                        ],
                        'plate_number' => $this->user->vehicle->plate_number,
                        'capacity' => $this->user->vehicle->capacity,
                        'year' => $this->user->vehicle->year,
                        'status' => $this->user->vehicle->status,
                    ] : null;
                }

                // If user is Rider (User), include tenant data (only if loaded)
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

                        // If user is Driver, include vehicle data
                        if ($notificationUser->user_type === Driver::class && $notificationUser->user instanceof Driver) {
                            // Try to access vehicle relation
                            try {
                                $vehicle = null;

                                // First check if relation is explicitly loaded
                                if ($notificationUser->user->relationLoaded('vehicle')) {
                                    $vehicle = $notificationUser->user->vehicle;
                                } else {
                                    // Try to get it from relations array (might be loaded via nested eager loading)
                                    $relations = $notificationUser->user->getRelations();
                                    if (isset($relations['vehicle'])) {
                                        $vehicle = $relations['vehicle'];
                                    } else {
                                        // Last resort: use loadMissing to load it if not already loaded
                                        // This will only work if the relation exists (which it does for Driver)
                                        $notificationUser->user->loadMissing('vehicle');
                                        $vehicle = $notificationUser->user->vehicle;
                                    }
                                }

                                if ($vehicle) {
                                    $userData['user']['vehicle'] = [
                                        'id' => $vehicle->id,
                                        'brand' => [
                                            'id' => $vehicle->vehicle_brand_id,
                                            'title' => $vehicle->vehicleBrand->title ?? '',
                                        ],
                                        'model' => [
                                            'id' => $vehicle->vehicle_model_id,
                                            'title' => $vehicle->vehicleModel->title ?? '',
                                        ],
                                        'type' => [
                                            'id' => $vehicle->vehicle_model_type_id,
                                            'title' => $vehicle->vehicleModelType->title ?? '',
                                        ],
                                        'plate_number' => $vehicle->plate_number,
                                        'capacity' => $vehicle->capacity,
                                        'year' => $vehicle->year,
                                        'status' => $vehicle->status,
                                    ];
                                }
                            } catch (\Exception $e) {
                                // Vehicle relation doesn't exist or failed to load - skip it
                            }
                        }

                        // If user is Rider (User), include tenant data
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
        return match ($userType) {
            User::class => NotificationUserType::RIDER->value,
            Driver::class => NotificationUserType::DRIVER->value,
            TenantAdmin::class => NotificationUserType::TENANT_ADMIN->value,
            Admin::class => NotificationUserType::ADMIN->value,
            default => NotificationUserType::RIDER->value,
        };
    }

    /**
     * Map user_type class to slug for display (rider, driver, tenant_admin, admin).
     */
    private function userTypeToSlug(string $userType): string
    {
        return match ($userType) {
            User::class => 'rider',
            Driver::class => 'driver',
            TenantAdmin::class => 'tenant_admin',
            Admin::class => 'admin',
            default => 'rider',
        };
    }
}
