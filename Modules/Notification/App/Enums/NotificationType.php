<?php

namespace Modules\Notification\App\Enums;

use Illuminate\Support\Facades\Lang;

enum NotificationType: string
{
    case CUSTOM = 'custom';

    // Trip Lifecycle Notifications
    case TRIP_REMINDER = 'trip_reminder';
    case TRIP_CREATED = 'trip_created';
    case TRIP_UPDATED = 'trip_updated';
    case TRIP_CANCELLED = 'trip_cancelled';
    case TRIP_COMPLETED = 'trip_completed';
    case TRIP_ASSIGNED = 'trip_assigned';
    case TRIP_STARTED = 'trip_started';
    case TRIP_ENDED = 'trip_ended';
    case TRIP_ENDED_RATING = 'trip_ended_rating';
    case PASSENGER_MISSED_PICKUP = 'passenger_missed_pickup';
    case TRIP_REQUEST_CREATED = 'trip_request_created';
    case TRIP_REQUEST_TENANT_CONFIRMED = 'trip_request_tenant_confirmed';
    case TRIP_REQUEST_REJECTED = 'trip_request_rejected';
    case TRIP_REQUEST_APPROVED = 'trip_request_approved';
    case PASSENGER_ATTENDED = 'passenger_attended'; // it means that rider arive and scan code and waiting for approve from driver to be confirmed
    case TRIP_APPROVED = 'trip_approved';
    case TRIP_APPROVAL_REVOKED = 'trip_approval_revoked';
    case TRIP_REPLACEMENT_REQUESTED = 'trip_replacement_requested';
    case TRIP_REPLACEMENT_APPROVED = 'trip_replacement_approved';
    case TRIP_REPLACEMENT_REJECTED = 'trip_replacement_rejected';

    // Live Tracking & Arrival Notifications
    case VEHICLE_APPROACHING_STOP = 'vehicle_approaching_stop';
    case VEHICLE_ARRIVED_AT_STOP = 'vehicle_arrived_at_stop';
    case VEHICLE_DELAY = 'vehicle_delay';
    case ROUTE_CHANGE = 'route_change';

    // Safety & Incident Notifications
    case SOS_ALERT_LEVEL_1 = 'sos_alert_level_1';
    case SOS_ALERT_LEVEL_2 = 'sos_alert_level_2';
    case BREAKDOWN_REPORTED = 'breakdown_reported';
    case REPLACEMENT_VEHICLE_DISPATCHED = 'replacement_vehicle_dispatched';
    case SPEED_VIOLATION = 'speed_violation';
    case UNAUTHORIZED_STOP = 'unauthorized_stop';

    // Booking & Cancellation Notifications
    case BOOKING_CONFIRMED = 'booking_confirmed';
    case BOOKING_CANCELLED = 'booking_cancelled';
    case CANCELLATION_PENALTY = 'cancellation_penalty';

    // Feedback & Communication
    case FEEDBACK_ACKNOWLEDGMENT = 'feedback_acknowledgment';
    case ADMIN_BROADCAST = 'admin_broadcast';
    case DRIVER_MESSAGE = 'driver_message';

    // HR & Driver Notifications
    case DRIVER_ASSIGNED = 'driver_assigned';
    case DRIVER_UNASSIGNED = 'driver_unassigned';
    case TIME_OFF_APPROVED = 'time_off_approved';
    case TIME_OFF_REJECTED = 'time_off_rejected';
    case RESIGNATION_ACKNOWLEDGED = 'resignation_acknowledged';
    case RESIGNATION_APPROVED = 'resignation_approved';
    case RESIGNATION_REJECTED = 'resignation_rejected';
    case PAYSLIP_AVAILABLE = 'payslip_available';
    case TRAINING_ASSIGNED = 'training_assigned';
    case TIME_OFF_REQUESTED = 'time_off_requested';
    case RESIGNATION_REQUESTED = 'resignation_requested';
    case EMERGENCY_REQUESTED = 'emergency_requested';

    // Vehicle Notifications
    case VEHICLE_ASSIGNED = 'vehicle_assigned';
    case VEHICLE_MAINTENANCE_DUE = 'vehicle_maintenance_due';
    case VEHICLE_MAINTENANCE_COMPLETED = 'vehicle_maintenance_completed';

    // User Management Notifications
    case USER_CREATED = 'user_created';
    case USER_UPDATED = 'user_updated';
    case USER_ACTIVATED = 'user_activated';
    case USER_DEACTIVATED = 'user_deactivated';

    // Tenant Notifications
    case TENANT_CREATED = 'tenant_created';
    case TENANT_UPDATED = 'tenant_updated';

    // Payment Notifications
    case PAYMENT_RECEIVED = 'payment_received';
    case PAYMENT_FAILED = 'payment_failed';

    // Policy & Miscellaneous
    case NEW_POLICY_UPDATE = 'new_policy_update';
    case HOLIDAY_CELEBRATION = 'holiday_celebration';
    case SYSTEM_ANNOUNCEMENT = 'system_announcement';
    case SYSTEM_UPDATE = 'system_update';

    /**
     * Get integer label for notification type
     * Returns sequential integer starting from 1
     */
    public function label(): int
    {
        return match ($this) {
            // Custom notifications
            self::CUSTOM => 1,

            // Trip Lifecycle Notifications // action ID will contain trip id
            self::TRIP_REMINDER => 2,
            self::TRIP_CREATED => 3,
            self::TRIP_UPDATED => 4,
            self::TRIP_CANCELLED => 5,
            self::TRIP_COMPLETED => 6,
            self::TRIP_ASSIGNED => 7,
            self::TRIP_STARTED => 8, // for Rider
            self::TRIP_ENDED => 9, // for Rider
            self::TRIP_ENDED_RATING => 9, // for Rider
            self::PASSENGER_ATTENDED => 10,
            self::TRIP_APPROVED => 39,
            self::TRIP_APPROVAL_REVOKED => 40,
            self::TRIP_REPLACEMENT_REQUESTED => 41,
            self::TRIP_REPLACEMENT_APPROVED => 42,
            self::TRIP_REPLACEMENT_REJECTED => 43,
            self::TRIP_REQUEST_CREATED => 37,
            self::TRIP_REQUEST_TENANT_CONFIRMED => 38,
            self::TRIP_REQUEST_REJECTED => 50,
            self::TRIP_REQUEST_APPROVED => 51,

            // Live Tracking & Arrival Notifications
            self::VEHICLE_APPROACHING_STOP => 11, // for Rider  ||  action ID will contain trip id
            self::VEHICLE_ARRIVED_AT_STOP => 12, // for Rider ||  action ID will contain trip id
            self::VEHICLE_DELAY => 13, // for Rider ||  action ID will contain trip id
            self::ROUTE_CHANGE => 14, // for Rider ||  action ID will contain trip id

            // Safety & Incident Notifications
            // self::SOS_ALERT_LEVEL_1 => 14,
            // self::SOS_ALERT_LEVEL_2 => 15,
            // self::BREAKDOWN_REPORTED => 16,
            // self::REPLACEMENT_VEHICLE_DISPATCHED => 17,
            self::SPEED_VIOLATION => 18,
            self::UNAUTHORIZED_STOP => 36,

            // Booking & Cancellation Notifications
            self::BOOKING_CONFIRMED => 19, // for Rider ||  action ID will contain trip id
            self::BOOKING_CANCELLED => 20, // for Rider ||  action ID will contain trip id
            // self::CANCELLATION_PENALTY => 21, // for Rider ||  action ID will contain trip id

            // Feedback & Communication
            // self::FEEDBACK_ACKNOWLEDGMENT => 22,
            // self::ADMIN_BROADCAST => 23,
            // self::DRIVER_MESSAGE => 24,

            // HR & Driver Notifications
            self::DRIVER_ASSIGNED => 25, // action ID will contain trip id
            self::DRIVER_UNASSIGNED => 26, // action ID will be empty
            self::TIME_OFF_APPROVED => 27, // action ID will contain time off id
            self::TIME_OFF_REJECTED => 28, // action ID will contain time off id
            self::RESIGNATION_ACKNOWLEDGED => 29, // action ID will contain resignation id
            self::RESIGNATION_APPROVED => 30, // action ID will contain resignation id
            self::RESIGNATION_REJECTED => 31, // action ID will contain resignation id
            self::PAYSLIP_AVAILABLE => 32, // action ID will contain payslip id
            // self::TRAINING_ASSIGNED => 31,
            self::TIME_OFF_REQUESTED => 33,
            self::RESIGNATION_REQUESTED => 34,
            self::EMERGENCY_REQUESTED => 35,

            // Vehicle Notifications
            // self::VEHICLE_ASSIGNED => 32,
            // self::VEHICLE_MAINTENANCE_DUE => 33,
            // self::VEHICLE_MAINTENANCE_COMPLETED => 34,

            // User Management Notifications
            // self::USER_CREATED => 35,
            // self::USER_UPDATED => 36,
            // self::USER_ACTIVATED => 37,
            // self::USER_DEACTIVATED => 38,

            // Tenant Notifications
            // self::TENANT_CREATED => 39,
            // self::TENANT_UPDATED => 40,

            // Payment Notifications
            // self::PAYMENT_RECEIVED => 41,
            // self::PAYMENT_FAILED => 42,

            // Policy & Miscellaneous
            // self::NEW_POLICY_UPDATE => 43,
            // self::HOLIDAY_CELEBRATION => 44,
            // self::SYSTEM_ANNOUNCEMENT => 45,
            self::SYSTEM_UPDATE => 48,

            // All other enum cases (exhaustive match to avoid UnhandledMatchError)
            default => 0,
        };
    }

    /**
     * Check if this is a system notification type
     */
    public function isSystem(): bool
    {
        return $this !== self::CUSTOM;
    }

    /**
     * Get all system notification types
     */
    public static function systemTypes(): array
    {
        return array_filter(
            self::cases(),
            fn ($type) => $type->isSystem()
        );
    }

    /**
     * Get translation key for title
     */
    public function getTitleTranslationKey(): string
    {
        return "notification::system.{$this->value}.title";
    }

    /**
     * Get translation key for message
     */
    public function getMessageTranslationKey(): string
    {
        return "notification::system.{$this->value}.message";
    }

    /**
     * Get translated title
     *
     * @param  string|null  $locale  Locale code (e.g., 'en', 'ar'). If null, uses current locale
     * @param  array  $replacements  Array of replacements for placeholders
     */
    public function getTitle(?string $locale = null, array $replacements = []): string
    {
        $key = $this->getTitleTranslationKey();
        $title = Lang::get($key, $replacements, $locale);

        // If translation not found, return the key or fallback
        if ($title === $key) {
            return $this->getDefaultTitle();
        }

        return $title;
    }

    /**
     * Get translated message
     *
     * @param  string|null  $locale  Locale code (e.g., 'en', 'ar'). If null, uses current locale
     * @param  array  $replacements  Array of replacements for placeholders
     */
    public function getMessage(?string $locale = null, array $replacements = []): string
    {
        $key = $this->getMessageTranslationKey();
        $message = Lang::get($key, $replacements, $locale);

        // If translation not found, return the key or fallback
        if ($message === $key) {
            return $this->getDefaultMessage();
        }

        return $message;
    }

    /**
     * Get translations for all supported locales
     *
     * @param  array  $locales  Array of locale codes (e.g., ['en', 'ar'])
     * @param  array  $replacements  Array of replacements for placeholders
     * @return array Array with locale as key and ['title' => ..., 'message' => ...] as value
     */
    public function getTranslations(array $locales = ['en', 'ar'], array $replacements = []): array
    {
        $translations = [];

        foreach ($locales as $locale) {
            $translations[$locale] = [
                'title' => $this->getTitle($locale, $replacements),
                'message' => $this->getMessage($locale, $replacements),
            ];
        }

        return $translations;
    }

    /**
     * Get default title (fallback)
     */
    protected function getDefaultTitle(): string
    {
        return match ($this) {
            self::CUSTOM => 'Notification',
            default => ucwords(str_replace('_', ' ', $this->value)),
        };
    }

    /**
     * Get default message (fallback)
     */
    protected function getDefaultMessage(): string
    {
        return 'You have a new notification.';
    }

    /**
     * Get category of notification type
     */
    public function getCategory(): string
    {
        return match (true) {
            in_array($this, [
                self::TRIP_REMINDER,
                self::TRIP_CREATED,
                self::TRIP_UPDATED,
                self::TRIP_CANCELLED,
                self::TRIP_COMPLETED,
                self::TRIP_ASSIGNED,
                self::TRIP_STARTED,
                self::TRIP_ENDED,
                self::TRIP_ENDED_RATING,
                self::PASSENGER_ATTENDED,
                self::PASSENGER_MISSED_PICKUP,
                self::TRIP_APPROVED,
                self::TRIP_APPROVAL_REVOKED,
                self::TRIP_REQUEST_CREATED,
                self::TRIP_REQUEST_TENANT_CONFIRMED,
                self::TRIP_REQUEST_REJECTED,
                self::TRIP_REQUEST_APPROVED,
                self::TRIP_REPLACEMENT_REQUESTED,
                self::TRIP_REPLACEMENT_APPROVED,
                self::TRIP_REPLACEMENT_REJECTED,
            ]) => 'trip_lifecycle',

            in_array($this, [
                self::VEHICLE_APPROACHING_STOP,
                self::VEHICLE_ARRIVED_AT_STOP,
                self::VEHICLE_DELAY,
                self::ROUTE_CHANGE,
            ]) => 'live_tracking',

            in_array($this, [
                self::SOS_ALERT_LEVEL_1,
                self::SOS_ALERT_LEVEL_2,
                self::BREAKDOWN_REPORTED,
                self::REPLACEMENT_VEHICLE_DISPATCHED,
                self::SPEED_VIOLATION,
                self::UNAUTHORIZED_STOP,
            ]) => 'safety_incident',

            in_array($this, [
                self::BOOKING_CONFIRMED,
                self::BOOKING_CANCELLED,
                self::CANCELLATION_PENALTY,
            ]) => 'booking',

            in_array($this, [
                self::FEEDBACK_ACKNOWLEDGMENT,
                self::ADMIN_BROADCAST,
                self::DRIVER_MESSAGE,
            ]) => 'communication',

            in_array($this, [
                self::DRIVER_ASSIGNED,
                self::DRIVER_UNASSIGNED,
                self::TIME_OFF_APPROVED,
                self::TIME_OFF_REJECTED,
                self::RESIGNATION_ACKNOWLEDGED,
                self::RESIGNATION_APPROVED,
                self::RESIGNATION_REJECTED,
                self::PAYSLIP_AVAILABLE,
                self::TRAINING_ASSIGNED,
                self::TIME_OFF_REQUESTED,
                self::RESIGNATION_REQUESTED,
                self::EMERGENCY_REQUESTED,
            ]) => 'hr_driver',

            default => 'miscellaneous',
        };
    }
}
