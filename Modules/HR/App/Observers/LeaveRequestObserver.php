<?php

declare(strict_types=1);

namespace Modules\HR\App\Observers;

use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\Admin\App\Models\Admin;
use Modules\HR\App\Enums\LeaveRequestStatusEnum;
use Modules\HR\App\Enums\LeaveRequestTypeEnum;
use Modules\HR\App\Models\LeaveRequest;
use Modules\Notification\App\Enums\NotificationAction;
use Modules\Notification\App\Enums\NotificationTarget;
use Modules\Notification\App\Enums\NotificationType;
use Modules\Notification\App\Services\NotificationService;

class LeaveRequestObserver
{
    /**
     * Create a new observer instance.
     */
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    /**
     * Handle the LeaveRequest "created" event.
     * Notify platform admins when a driver submits a time-off or emergency leave request.
     */
    public function created(LeaveRequest $leaveRequest): void
    {
        $this->sendRequestSubmittedNotificationToAdmins($leaveRequest);
    }

    /**
     * Handle the LeaveRequest "updated" event.
     */
    public function updated(LeaveRequest $leaveRequest): void
    {
        if ($leaveRequest->isDirty('status') && $leaveRequest->status === LeaveRequestStatusEnum::APPROVED) {
            $originalStatus = $leaveRequest->getOriginal('status');

            if ($originalStatus !== LeaveRequestStatusEnum::APPROVED) {
                $this->sendApprovedNotification($leaveRequest);
            }
        }

        if ($leaveRequest->isDirty('status') && $leaveRequest->status === LeaveRequestStatusEnum::REJECTED) {
            $originalStatus = $leaveRequest->getOriginal('status');

            if ($originalStatus !== LeaveRequestStatusEnum::REJECTED) {
                $this->sendRejectedNotification($leaveRequest);
            }
        }
    }

    /**
     * Sends notification to the driver when leave request is approved.
     *
     * @param  LeaveRequest  $leaveRequest  The leave request instance
     */
    protected function sendApprovedNotification(LeaveRequest $leaveRequest): void
    {
        if (empty($leaveRequest->driver_id)) {
            Log::warning('Attempted to send leave request approved notification without driver_id', [
                'leave_request_id' => $leaveRequest->id,
            ]);

            return;
        }

        $driver = $leaveRequest->driver;

        if (! $driver) {
            Log::warning('Driver not found for leave request approved notification', [
                'leave_request_id' => $leaveRequest->id,
                'driver_id' => $leaveRequest->driver_id,
            ]);

            return;
        }

        try {
            // RequestTimezone cast returns strings, so we need to parse them to Carbon for formatting
            $startDate = $leaveRequest->start_date
                ? (is_string($leaveRequest->start_date)
                    ? Carbon::parse($leaveRequest->start_date)->format('M d, Y')
                    : $leaveRequest->start_date->format('M d, Y'))
                : 'Not specified';

            $endDate = $leaveRequest->end_date
                ? (is_string($leaveRequest->end_date)
                    ? Carbon::parse($leaveRequest->end_date)->format('M d, Y')
                    : $leaveRequest->end_date->format('M d, Y'))
                : 'Not specified';

            $replacements = [
                'StartDate' => $startDate,
                'EndDate' => $endDate,
            ];

            $this->notificationService->sendSystemNotification(
                NotificationType::TIME_OFF_APPROVED,
                $driver,
                $replacements,
                ['database', 'fcm'],
                [
                    'driver_id' => $driver->id,
                    'action_type' => NotificationAction::LEAVE_REQUEST->value,
                    'action_id' => $leaveRequest->id,
                ],
                 NotificationTarget::SPECIFIC_DRIVERS->value
            );

            Log::info('Leave request approved notification sent successfully', [
                'leave_request_id' => $leaveRequest->id,
                'driver_id' => $driver->id,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send leave request approved notification', [
                'leave_request_id' => $leaveRequest->id,
                'driver_id' => $driver->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }

    /**
     * Sends notification to the driver when leave request is rejected.
     *
     * @param  LeaveRequest  $leaveRequest  The leave request instance
     */
    protected function sendRejectedNotification(LeaveRequest $leaveRequest): void
    {
        if (empty($leaveRequest->driver_id)) {
            Log::warning('Attempted to send leave request rejected notification without driver_id', [
                'leave_request_id' => $leaveRequest->id,
            ]);

            return;
        }

        $driver = $leaveRequest->driver;

        if (! $driver) {
            Log::warning('Driver not found for leave request rejected notification', [
                'leave_request_id' => $leaveRequest->id,
                'driver_id' => $leaveRequest->driver_id,
            ]);

            return;
        }

        try {
            $replacements = [
                'ReasonEn' => $leaveRequest->hr_comments ?? 'No reason provided',
                'ReasonAr' => $leaveRequest->hr_comments ?? 'لا يوجد سبب',
            ];

            $this->notificationService->sendSystemNotification(
                NotificationType::TIME_OFF_REJECTED,
                $driver,
                $replacements,
                ['database', 'fcm'],
                [
                    'driver_id' => $driver->id,
                    'action_type' => NotificationAction::LEAVE_REQUEST->value,
                    'action_id' => $leaveRequest->id,
                ],
                NotificationTarget::SPECIFIC_DRIVERS->value
            );

            Log::info('Leave request rejected notification sent successfully', [
                'leave_request_id' => $leaveRequest->id,
                'driver_id' => $driver->id,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send leave request rejected notification', [
                'leave_request_id' => $leaveRequest->id,
                'driver_id' => $driver->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }

    /**
     * Send notification to all platform admins when a leave request is submitted.
     */
    protected function sendRequestSubmittedNotificationToAdmins(LeaveRequest $leaveRequest): void
    {
        if (empty($leaveRequest->driver_id)) {
            return;
        }

        $driver = $leaveRequest->driver;
        if (! $driver) {
            Log::warning('Driver not found for leave request admin notification', [
                'leave_request_id' => $leaveRequest->id,
                'driver_id' => $leaveRequest->driver_id,
            ]);

            return;
        }

        $startDate = $leaveRequest->start_date
            ? (is_string($leaveRequest->start_date)
                ? Carbon::parse($leaveRequest->start_date)->format('M d, Y')
                : $leaveRequest->start_date->format('M d, Y'))
            : 'Not specified';

        $endDate = $leaveRequest->end_date
            ? (is_string($leaveRequest->end_date)
                ? Carbon::parse($leaveRequest->end_date)->format('M d, Y')
                : $leaveRequest->end_date->format('M d, Y'))
            : 'Not specified';

        $replacements = [
            'driver_name' => $driver->name ?? 'N/A',
            'StartDate' => $startDate,
            'EndDate' => $endDate,
        ];

        $type = $leaveRequest->request_type === LeaveRequestTypeEnum::EMERGENCY_LEAVE
            ? NotificationType::EMERGENCY_REQUESTED
            : NotificationType::TIME_OFF_REQUESTED;

        $data = [
            'action_type' => NotificationAction::LEAVE_REQUEST->value,
            'action_id' => $leaveRequest->id,
        ];

        try {
            $admins = Admin::all();
            foreach ($admins as $admin) {
                try {
                    $this->notificationService->sendSystemNotification(
                        $type,
                        $admin,
                        $replacements,
                        ['database', 'fcm'],
                        $data,
                        NotificationTarget::SPECIFIC_ADMINS->value
                    );
                } catch (\Exception $e) {
                    Log::error('Failed to send leave request notification to admin', [
                        'admin_id' => $admin->id,
                        'leave_request_id' => $leaveRequest->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Exception $e) {
            Log::error('Failed to send leave request submitted notifications to admins', [
                'leave_request_id' => $leaveRequest->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
