<?php

declare(strict_types=1);

namespace Modules\HR\App\Observers;

use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\Admin\App\Models\Admin;
use Modules\HR\App\Enums\ResignationRequestStatusEnum;
use Modules\HR\App\Models\ResignationRequest;
use Modules\Notification\App\Enums\NotificationAction;
use Modules\Notification\App\Enums\NotificationTarget;
use Modules\Notification\App\Enums\NotificationType;
use Modules\Notification\App\Services\NotificationService;

class ResignationRequestObserver
{
    /**
     * Create a new observer instance.
     */
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    /**
     * Handle the ResignationRequest "created" event.
     * Notify platform admins when a driver submits a resignation request.
     */
    public function created(ResignationRequest $resignationRequest): void
    {
        $this->sendRequestSubmittedNotificationToAdmins($resignationRequest);
    }

    /**
     * Handle the ResignationRequest "updated" event.
     */
    public function updated(ResignationRequest $resignationRequest): void
    {
        // Check if status changed to APPROVED
        if ($resignationRequest->isDirty('status') && $resignationRequest->status === ResignationRequestStatusEnum::APPROVED) {
            $originalStatus = $resignationRequest->getOriginal('status');

            if ($originalStatus !== ResignationRequestStatusEnum::APPROVED) {
                $this->sendApprovedNotification($resignationRequest);
            }
        }

        // Check if status changed to REJECTED
        if ($resignationRequest->isDirty('status') && $resignationRequest->status === ResignationRequestStatusEnum::REJECTED) {
            $originalStatus = $resignationRequest->getOriginal('status');

            if ($originalStatus !== ResignationRequestStatusEnum::REJECTED) {
                $this->sendRejectedNotification($resignationRequest);
            }
        }
    }

    /**
     * Sends notification to the driver when resignation request is approved.
     *
     * @param  ResignationRequest  $resignationRequest  The resignation request instance
     */
    protected function sendApprovedNotification(ResignationRequest $resignationRequest): void
    {
        if (empty($resignationRequest->driver_id)) {
            Log::warning('Attempted to send resignation request approved notification without driver_id', [
                'resignation_request_id' => $resignationRequest->id,
            ]);

            return;
        }

        $driver = $resignationRequest->driver;

        if (! $driver) {
            Log::warning('Driver not found for resignation request approved notification', [
                'resignation_request_id' => $resignationRequest->id,
                'driver_id' => $resignationRequest->driver_id,
            ]);

            return;
        }

        try {
            // RequestTimezone cast returns a string, so we need to parse it to Carbon
            $lastWorkingDay = $resignationRequest->last_working_day
                ? (is_string($resignationRequest->last_working_day)
                    ? Carbon::parse($resignationRequest->last_working_day)
                    : $resignationRequest->last_working_day)
                : null;

            $replacements = [
                'LastWorkingDay' => $lastWorkingDay
                    ? $lastWorkingDay
                    : 'Not specified',
            ];

            $this->notificationService->sendSystemNotification(
                NotificationType::RESIGNATION_APPROVED,
                $driver,
                $replacements,
                ['database', 'fcm'],
                [
                    'driver_id' => $driver->id,
                    'action_type' => NotificationAction::RESIGNATION->value,
                    'action_id' => $resignationRequest->id,
                ],
                NotificationTarget::SPECIFIC_DRIVERS->value
            );

            Log::info('Resignation request approved notification sent successfully', [
                'resignation_request_id' => $resignationRequest->id,
                'driver_id' => $driver->id,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send resignation request approved notification', [
                'resignation_request_id' => $resignationRequest->id,
                'driver_id' => $driver->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }

    /**
     * Sends notification to the driver when resignation request is rejected.
     *
     * @param  ResignationRequest  $resignationRequest  The resignation request instance
     */
    protected function sendRejectedNotification(ResignationRequest $resignationRequest): void
    {
        if (empty($resignationRequest->driver_id)) {
            Log::warning('Attempted to send resignation request rejected notification without driver_id', [
                'resignation_request_id' => $resignationRequest->id,
            ]);

            return;
        }

        $driver = $resignationRequest->driver;

        if (! $driver) {
            Log::warning('Driver not found for resignation request rejected notification', [
                'resignation_request_id' => $resignationRequest->id,
                'driver_id' => $resignationRequest->driver_id,
            ]);

            return;
        }

        try {
            $replacements = [
                'Reason' => $resignationRequest->hr_comments ?? '---',
            ];

            $this->notificationService->sendSystemNotification(
                NotificationType::RESIGNATION_REJECTED,
                $driver,
                $replacements,
                ['database', 'fcm'],
                [
                    'driver_id' => $driver->id,
                    'action_type' => NotificationAction::RESIGNATION->value,
                    'action_id' => $resignationRequest->id,
                ],
                NotificationTarget::SPECIFIC_DRIVERS->value
            );

            Log::info('Resignation request rejected notification sent successfully', [
                'resignation_request_id' => $resignationRequest->id,
                'driver_id' => $driver->id,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send resignation request rejected notification', [
                'resignation_request_id' => $resignationRequest->id,
                'driver_id' => $driver->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }

    /**
     * Send notification to all platform admins when a resignation request is submitted.
     */
    protected function sendRequestSubmittedNotificationToAdmins(ResignationRequest $resignationRequest): void
    {
        if (empty($resignationRequest->driver_id)) {
            return;
        }

        $driver = $resignationRequest->driver;
        if (! $driver) {
            Log::warning('Driver not found for resignation request admin notification', [
                'resignation_request_id' => $resignationRequest->id,
                'driver_id' => $resignationRequest->driver_id,
            ]);

            return;
        }

        $replacements = [
            'driver_name' => $driver->name ?? 'N/A',
        ];

        $data = [
            'action_type' => NotificationAction::RESIGNATION->value,
            'action_id' => $resignationRequest->id,
        ];

        try {
            $admins = Admin::all();
            foreach ($admins as $admin) {
                try {
                    $this->notificationService->sendSystemNotification(
                        NotificationType::RESIGNATION_REQUESTED,
                        $admin,
                        $replacements,
                        ['database', 'fcm'],
                        $data,
                        NotificationTarget::SPECIFIC_ADMINS->value
                    );
                } catch (\Exception $e) {
                    Log::error('Failed to send resignation request notification to admin', [
                        'admin_id' => $admin->id,
                        'resignation_request_id' => $resignationRequest->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Exception $e) {
            Log::error('Failed to send resignation request submitted notifications to admins', [
                'resignation_request_id' => $resignationRequest->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
