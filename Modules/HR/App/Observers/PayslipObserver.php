<?php

declare(strict_types=1);

namespace Modules\HR\App\Observers;

use Illuminate\Support\Facades\Log;
use Modules\HR\App\Models\Payslip;
use Modules\Notification\App\Enums\NotificationAction;
use Modules\Notification\App\Enums\NotificationTarget;
use Modules\Notification\App\Enums\NotificationType;
use Modules\Notification\App\Services\NotificationService;

class PayslipObserver
{
    /**
     * Create a new observer instance.
     */
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    /**
     * Handle the Payslip "created" event.
     */
    public function created(Payslip $payslip): void
    {
        $this->sendPayslipAvailableNotification($payslip);
    }

    /**
     * Sends notification to the driver when a payslip is created.
     *
     * @param  Payslip  $payslip  The payslip instance
     */
    protected function sendPayslipAvailableNotification(Payslip $payslip): void
    {
        if (empty($payslip->driver_id)) {
            Log::warning('Attempted to send payslip available notification without driver_id', [
                'payslip_id' => $payslip->id,
            ]);

            return;
        }

        $driver = $payslip->driver;

        if (! $driver) {
            Log::warning('Driver not found for payslip available notification', [
                'payslip_id' => $payslip->id,
                'driver_id' => $payslip->driver_id,
            ]);

            return;
        }

        try {
            $replacements = [
                'Month' => $payslip->formatted_period,
            ];

            $this->notificationService->sendSystemNotification(
                NotificationType::PAYSLIP_AVAILABLE,
                $driver,
                $replacements,
                ['database', 'fcm'],
                [
                    'driver_id' => $driver->id,
                    'action_type' => NotificationAction::PAYSLIP->value,
                    'action_id' => $payslip->id,
                ],
                 NotificationTarget::SPECIFIC_DRIVERS->value
            );

            Log::info('Payslip available notification sent successfully', [
                'payslip_id' => $payslip->id,
                'driver_id' => $driver->id,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send payslip available notification', [
                'payslip_id' => $payslip->id,
                'driver_id' => $driver->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }
}

