<?php

return [
    // Trip Lifecycle Notifications
    // Note: trip_reminder removed - using real-time notifications instead
    'trip_created' => [
        'title' => 'New Trip Created',
        'message' => 'A new trip has been created: :trip_name',
    ],
    'trip_updated' => [
        'title' => 'Trip Updated',
        'message' => 'Trip :trip_name has been updated.',
    ],
    'trip_cancelled' => [
        'title' => 'Trip Cancelled',
        'message' => 'Trip :TripCode scheduled at :TripTime has been cancelled.',
    ],
    'trip_completed' => [
        'title' => 'Trip Completed',
        'message' => 'Trip :trip_name has been completed successfully.',
    ],
    'trip_assigned' => [
        'title' => 'Trip Assigned',
        'message' => 'You have been assigned to Trip :TripCode on :TripDate at :TripTime. Please be ready and on time.',
    ],
    'trip_started' => [
        'title' => 'Trip Started :relation',
        'message' => 'Your trip :trip_code has started on :trip_date at :start_time. Please be ready for pickup.',
    ],
    'trip_ended' => [
        'title' => 'Trip Ended',
        'message' => 'Trip :TripCode has ended at :EndTime. Distance traveled: :KM km.',
    ],
    'trip_ended_rating' => [
        'title' => 'Rate Your Trip Now!',
        'message' => 'Your trip :TripCode is completed. Rate your experience now to help us improve your service.',
    ],
    'passenger_missed_pickup' => [
        'title' => 'Passenger Missed Pickup',
        'message' => 'The passenger did not board the trip :trip_code on :trip_date from :stop_name. Absence marked at :marked_at.',
    ],
    'passenger_attended' => [
        'title' => 'Passenger Arrived and Waiting for Confirmation',
        'message' => 'The passenger :passenger_name arrived at the trip :trip_code on :trip_date from :stop_name at :marked_at and waiting for confirmation from driver.',
    ],
    'trip_request_created' => [
        'title' => 'Trip Request Created',
        'message' => ':RequestType request created by :RiderName (Request #:request_id).',
    ],
    'trip_request_tenant_confirmed' => [
        'title' => 'Trip Request Approved by Tenant Admin',
        'message' => 'Request #:request_id was approved by Tenant Admin and now requires Admin approval.',
    ],
    'trip_request_rejected' => [
        'title' => 'Trip Request Rejected',
        'message' => 'Request #:request_id has been rejected.',
    ],
    'trip_request_approved' => [
        'title' => 'Trip Request Approved',
        'message' => 'Request #:request_id has been approved.',
    ],
    'trip_approved' => [
        'title' => 'Trip Approved',
        'message' => 'Trip :TripCode scheduled on :TripDate at :TripTime has been approved.',
    ],
    'trip_approval_revoked' => [
        'title' => 'Trip Approval Revoked',
        'message' => 'Approval for Trip :TripCode scheduled on :TripDate at :TripTime has been revoked.',
    ],
    'trip_replacement_requested' => [
        'title' => 'Trip Replacement Request',
        'message' => 'Rider :rider_name requested to replace from Trip :old_trip_code to Trip :new_trip_code on :trip_date.',
    ],
    'trip_replacement_approved' => [
        'title' => 'Trip Replacement Approved :relation',
        'message' => 'Your request to replace to Trip :new_trip_code has been approved.',
    ],
    'trip_replacement_rejected' => [
        'title' => 'Trip Replacement Rejected :relation',
        'message' => 'Your request to replace to Trip :new_trip_code has been rejected. Reason: :reason.',
    ],

    // Live Tracking & Arrival Notifications
    'vehicle_approaching_stop' => [
        'title' => 'Vehicle Approaching Your Stop :relation',
        'message' => 'The driver is approaching! Your trip :trip_code will arrive at :stop_name around :arrival_time. Please be ready.',
    ],
    'vehicle_arrived_at_stop' => [
        'title' => 'Vehicle Arrived at Your Stop :relation',
        'message' => 'The vehicle has arrived at your stop :stop_name. Please be ready.',
    ],
    'vehicle_delay' => [
        'title' => 'Trip Delay',
        'message' => 'Your trip :TripCode is delayed by approximately :DelayMinutes minutes.',
    ],
    'route_change' => [
        'title' => 'Route Change',
        'message' => 'Trip :TripCode has taken a different route. New ETA to :Destination is :ETA.',
    ],

    // Safety & Incident Notifications
    'sos_alert_level_1' => [
        'title' => 'SOS Alert',
        'message' => 'SOS triggered by Driver :DriverName on Trip :TripCode. Location: :Location.',
    ],
    'sos_alert_level_2' => [
        'title' => 'Critical SOS Alert',
        'message' => 'Critical SOS from Trip :TripCode. Immediate response required.',
    ],
    'breakdown_reported' => [
        'title' => 'Vehicle Breakdown',
        'message' => 'Vehicle :VehiclePlate assigned to Trip :TripCode has reported a breakdown.',
    ],
    'replacement_vehicle_dispatched' => [
        'title' => 'Replacement Vehicle',
        'message' => 'A replacement vehicle :VehiclePlate has been dispatched for Trip :TripCode. ETA: :ETA.',
    ],
    'speed_violation' => [
        'title' => 'Speed Violation',
        'message' => 'Speed violation detected: :Speed km/h in Trip :TripCode.',
    ],
    'unauthorized_stop' => [
        'title' => 'Unauthorized Stop',
        'message' => 'Unauthorized stop detected for Trip :TripCode. Driver: :driver_name, Vehicle: :vehicle_plate.',
    ],

    // Booking & Cancellation Notifications
    'booking_confirmed' => [
        'title' => 'Attendance Confirmed',
        'message' => 'Your attendance for Trip :trip_code on :trip_date from :stop_name is confirmed at :confirmed_at.',
    ],
    'booking_cancelled' => [
        'title' => 'Attendance Cancelled',
        'message' => 'Your attendance for Trip :TripCode has been cancelled due to :Reason.',
    ],
    'cancellation_penalty' => [
        'title' => 'Cancellation Penalty',
        'message' => 'A penalty has been applied for late cancellation of Trip :TripCode.',
    ],

    // Feedback & Communication
    'feedback_acknowledgment' => [
        'title' => 'Thank You for Your Feedback',
        'message' => 'Thank you for your feedback on Trip :TripCode. We value your input.',
    ],
    'admin_broadcast' => [
        'title' => ':MessageTitle',
        'message' => ':MessageTitle: :MessageBody',
    ],
    'driver_message' => [
        'title' => 'Message from Driver',
        'message' => 'Driver :DriverName: :MessageBody',
    ],

    // HR & Driver Notifications
    'driver_assigned' => [
        'title' => 'Driver Assigned',
        'message' => 'Driver :driver_name has been assigned.',
    ],
    'driver_unassigned' => [
        'title' => 'Driver Unassigned',
        'message' => 'Driver :driver_name has been unassigned.',
    ],
    'time_off_approved' => [
        'title' => 'Time-Off Approved',
        'message' => 'Your time-off request from :StartDate to :EndDate has been approved.',
    ],
    'time_off_rejected' => [
        'title' => 'Time-Off Rejected',
        'message' => 'Your time-off request has been rejected. Reason: :ReasonEn.',
    ],
    'resignation_acknowledged' => [
        'title' => 'Resignation Received',
        'message' => 'Your resignation request has been received and is under review.',
    ],
    'resignation_approved' => [
        'title' => 'Resignation Approved',
        'message' => 'Your resignation request has been approved. Your last working day is :LastWorkingDay.',
    ],
    'resignation_rejected' => [
        'title' => 'Resignation Rejected',
        'message' => 'Your resignation request has been rejected. Reason: :Reason.',
    ],
    'payslip_available' => [
        'title' => 'Payslip Available',
        'message' => 'Your payslip for :Month is now available in the app.',
    ],
    'training_assigned' => [
        'title' => 'Training Assigned',
        'message' => 'You have been assigned training: :CourseName. Completion required by :DueDate.',
    ],
    'time_off_requested' => [
        'title' => 'Time-Off Request Submitted',
        'message' => 'Time-off request submitted by :driver_name from :StartDate to :EndDate. Please review.',
    ],
    'resignation_requested' => [
        'title' => 'Resignation Request Submitted',
        'message' => 'Resignation requested by :driver_name. Please review.',
    ],
    'emergency_requested' => [
        'title' => 'Emergency Leave Request Submitted',
        'message' => 'Emergency leave requested by :driver_name from :StartDate to :EndDate. Please review.',
    ],

    // Vehicle Notifications
    'vehicle_assigned' => [
        'title' => 'Vehicle Assigned',
        'message' => 'Vehicle :vehicle_name has been assigned.',
    ],
    'vehicle_maintenance_due' => [
        'title' => 'Vehicle Maintenance Due',
        'message' => 'Vehicle :vehicle_name maintenance is due on :due_date.',
    ],
    'vehicle_maintenance_completed' => [
        'title' => 'Vehicle Maintenance Completed',
        'message' => 'Vehicle :vehicle_name maintenance has been completed.',
    ],

    // User Management Notifications
    'user_created' => [
        'title' => 'User Created',
        'message' => 'A new user :user_name has been created.',
    ],
    'user_updated' => [
        'title' => 'User Updated',
        'message' => 'User :user_name details have been updated.',
    ],
    'user_activated' => [
        'title' => 'User Activated',
        'message' => 'User account :user_name has been activated.',
    ],
    'user_deactivated' => [
        'title' => 'User Deactivated',
        'message' => 'User account :user_name has been deactivated.',
    ],

    // Tenant Notifications
    'tenant_created' => [
        'title' => 'Tenant Created',
        'message' => 'A new tenant :tenant_name has been created.',
    ],
    'tenant_updated' => [
        'title' => 'Tenant Updated',
        'message' => 'Tenant :tenant_name details have been updated.',
    ],

    // Payment Notifications
    'payment_received' => [
        'title' => 'Payment Received',
        'message' => 'Payment of :amount has been received.',
    ],
    'payment_failed' => [
        'title' => 'Payment Failed',
        'message' => 'Payment of :amount has failed. Please try again.',
    ],

    // Policy & Miscellaneous
    'new_policy_update' => [
        'title' => 'New Policy Update',
        'message' => 'New policy update: :PolicyTitle. Please review.',
    ],
    'holiday_celebration' => [
        'title' => 'Holiday Celebration',
        'message' => 'Happy :Occasion! Wishing you a wonderful day.',
    ],
    'system_announcement' => [
        'title' => 'System Announcement',
        'message' => ':AnnouncementTitle: :AnnouncementBody',
    ],
    'system_update' => [
        'title' => 'System Update',
        'message' => 'System has been updated: :message',
    ],
];
