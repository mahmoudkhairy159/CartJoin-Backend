<?php

return [
    // Trip Lifecycle Notifications - إشعارات دورة حياة الرحلة
    // Note: trip_reminder removed - using real-time notifications instead
    'trip_created' => [
        'title' => 'رحلة جديدة تم إنشاؤها',
        'message' => 'تم إنشاء رحلة جديدة: :trip_name',
    ],
    'trip_updated' => [
        'title' => 'تم تحديث الرحلة',
        'message' => 'تم تحديث الرحلة :trip_name.',
    ],
    'trip_cancelled' => [
        'title' => 'تم إلغاء الرحلة',
        'message' => 'تم إلغاء الرحلة :TripCode المجدولة في :TripTime.',
    ],
    'trip_completed' => [
        'title' => 'تم إكمال الرحلة',
        'message' => 'تم إكمال الرحلة :trip_name بنجاح.',
    ],
    'trip_assigned' => [
        'title' => 'تم تعيينك لرحلة',
        'message' => 'تم تعيينك للرحلة رقم :TripCode بتاريخ :TripDate الساعة :TripTime. يرجى الاستعداد والالتزام بالموعد.',
    ],
    'trip_started' => [
        'title' => 'بدأت الرحلة :relation',
        'message' => 'بدأت رحلتك :trip_code في :trip_date الساعة :start_time. يرجى الاستعداد للانطلاق.',
    ],
    'trip_ended' => [
        'title' => 'انتهت الرحلة',
        'message' => 'انتهت الرحلة :TripCode في :EndTime. المسافة المقطوعة: :KM كم.',
    ],
    'trip_ended_rating' => [
        'title' => 'تقييم رحلتك الآن!',
        'message' => 'رحلتك :TripCode انتهت. قيم التجربة الآن لمساعدتنا على تحسين خدمتك القادمة.',
    ],
    'passenger_missed_pickup' => [
        'title' => 'الراكب لم يصعد إلى الرحلة',
        'message' => 'لم يصعد الراكب إلى الرحلة :trip_code بتاريخ :trip_date من موقف :stop_name. تم تسجيل الغياب في الساعة :marked_at.',
    ],
    'passenger_attended' => [
        'title' => 'الراكب وصل وينتظر التأكيد',
        'message' => 'الراكب :passenger_name وصل إلى الرحلة :trip_code بتاريخ :trip_date من موقف :stop_name في الساعة :marked_at وينتظر التأكيد من السائق.',
    ],
    'trip_request_created' => [
        'title' => 'تم إنشاء طلب رحلة',
        'message' => 'تم إنشاء طلب :RequestType بواسطة :RiderName (رقم الطلب: :request_id).',
    ],
    'trip_request_tenant_confirmed' => [
        'title' => 'تمت الموافقة على طلب الرحلة من مسؤول الشركة',
        'message' => 'تمت الموافقة على الطلب رقم :request_id من مسؤول الشركة ويتطلب الآن موافقة الأدمن.',
    ],
    'trip_request_rejected' => [
        'title' => 'تم رفض طلب الرحلة',
        'message' => 'تم رفض طلب الرحلة رقم :request_id.',
    ],
    'trip_request_approved' => [
        'title' => 'تمت الموافقة على طلب الرحلة',
        'message' => 'تمت الموافقة على طلب الرحلة رقم :request_id.',
    ],
    'trip_approved' => [
        'title' => 'تمت الموافقة على الرحلة',
        'message' => 'تمت الموافقة على الرحلة :TripCode المجدولة بتاريخ :TripDate الساعة :TripTime.',
    ],
    'trip_approval_revoked' => [
        'title' => 'تم سحب الموافقة على الرحلة',
        'message' => 'تم سحب الموافقة على الرحلة :TripCode المجدولة بتاريخ :TripDate الساعة :TripTime.',
    ],
    'trip_replacement_requested' => [
        'title' => 'طلب استبدال رحلة',
        'message' => 'طلب الراكب :rider_name استبدال الرحلة :old_trip_code بالرحلة :new_trip_code بتاريخ :trip_date.',
    ],
    'trip_replacement_approved' => [
        'title' => 'تمت الموافقة على طلب استبدال الرحلة :relation',
        'message' => 'تمت الموافقة على طلبك لاستبدال الرحلة الى: :new_trip_code.',
    ],
    'trip_replacement_rejected' => [
        'title' => 'تم رفض طلب استبدال الرحلة :relation',
        'message' => 'تم رفض طلبك لاستبدال الرحلة الى: :new_trip_code. السبب: :reason.',
    ],

    // Live Tracking & Arrival Notifications - إشعارات التتبع المباشر والوصول
    'vehicle_approaching_stop' => [
        'title' => 'المركبة تقترب من موقفك :relation',
        'message' => 'السائق يقترب! رحلتك :trip_code ستصل إلى :stop_name حوالي الساعة :arrival_time. يرجى الاستعداد.',
    ],
    'vehicle_arrived_at_stop' => [
        'title' => 'المركبة وصلت إلى موقفك :relation',
        'message' => 'المركبة وصلت إلى موقفك :stop_name. يرجى الاستعداد.',
    ],
    'vehicle_delay' => [
        'title' => 'تأخير الرحلة',
        'message' => 'رحلتك :TripCode متأخرة بحوالي :DelayMinutes دقيقة.',
    ],
    'route_change' => [
        'title' => 'تغيير المسار',
        'message' => 'رحلتك :TripCode سلكت طريقًا مختلفًا. وقت الوصول الجديد إلى :Destination هو :ETA.',
    ],

    // Safety & Incident Notifications - إشعارات السلامة والحوادث
    'sos_alert_level_1' => [
        'title' => 'إشارة طوارئ',
        'message' => 'إشارة طوارئ من السائق :DriverName في الرحلة :TripCode. الموقع: :Location.',
    ],
    'sos_alert_level_2' => [
        'title' => 'إشارة طوارئ حرجة',
        'message' => 'إشارة طوارئ حرجة من الرحلة :TripCode. التدخل الفوري مطلوب.',
    ],
    'breakdown_reported' => [
        'title' => 'عطل المركبة',
        'message' => 'المركبة :VehiclePlate في الرحلة :TripCode أبلغت عن عطل.',
    ],
    'replacement_vehicle_dispatched' => [
        'title' => 'مركبة بديلة',
        'message' => 'تم إرسال مركبة بديلة :VehiclePlate للرحلة :TripCode. وقت الوصول المتوقع: :ETA.',
    ],
    'speed_violation' => [
        'title' => 'مخالفة سرعة',
        'message' => 'تم رصد مخالفة سرعة: :Speed كم/س في الرحلة :TripCode.',
    ],
    'unauthorized_stop' => [
        'title' => 'توقف غير مصرح به',
        'message' => 'تم رصد توقف غير مصرح به في الرحلة :TripCode. السائق: :driver_name، المركبة: :vehicle_plate.',
    ],

    // Booking & Cancellation Notifications - إشعارات الحجز والإلغاء
    'booking_confirmed' => [
        'title' => 'تم تأكيد الحضور',
        'message' => 'تم تأكيد حضورك للرحلة :trip_code بتاريخ :trip_date من موقف :stop_name. تم التأكيد في الساعة :confirmed_at.',
    ],
    'booking_cancelled' => [
        'title' => 'تم إلغاء الحجز',
        'message' => 'تم إلغاء حجزك للرحلة :TripCode بسبب :Reason.',
    ],
    'cancellation_penalty' => [
        'title' => 'غرامة الإلغاء',
        'message' => 'تم تطبيق غرامة لإلغاء متأخر للرحلة :TripCode.',
    ],

    // Feedback & Communication - التعليقات والتواصل
    'feedback_acknowledgment' => [
        'title' => 'شكراً لملاحظاتك',
        'message' => 'شكرًا لملاحظاتك على الرحلة :TripCode. نحن نقدر رأيك.',
    ],
    'admin_broadcast' => [
        'title' => ':MessageTitle',
        'message' => ':MessageTitle: :MessageBody',
    ],
    'driver_message' => [
        'title' => 'رسالة من السائق',
        'message' => 'السائق :DriverName: :MessageBody',
    ],

    // HR & Driver Notifications - إشعارات الموارد البشرية والسائقين
    'driver_assigned' => [
        'title' => 'تم تعيين السائق',
        'message' => 'تم تعيين السائق :driver_name.',
    ],
    'driver_unassigned' => [
        'title' => 'تم إلغاء تعيين السائق',
        'message' => 'تم إلغاء تعيين السائق :driver_name.',
    ],
    'time_off_approved' => [
        'title' => 'تمت الموافقة على الإجازة',
        'message' => 'تمت الموافقة على طلب الإجازة من :StartDate إلى :EndDate.',
    ],
    'time_off_rejected' => [
        'title' => 'تم رفض طلب الإجازة',
        'message' => 'تم رفض طلب الإجازة. السبب: :ReasonAr.',
    ],
    'resignation_acknowledged' => [
        'title' => 'تم استلام طلب الاستقالة',
        'message' => 'تم استلام طلب الاستقالة الخاص بك وهو قيد المراجعة.',
    ],
    'resignation_approved' => [
        'title' => 'تمت الموافقة على الاستقالة',
        'message' => 'تمت الموافقة على طلب الاستقالة الخاص بك. آخر يوم عمل هو :LastWorkingDay.',
    ],
    'resignation_rejected' => [
        'title' => 'تم رفض طلب الاستقالة',
        'message' => 'تم رفض طلب الاستقالة الخاص بك. السبب: :Reason.',
    ],
    'payslip_available' => [
        'title' => 'كشف المرتب متاح',
        'message' => 'كشوف المرتبات لشهر :Month متاحة الآن في التطبيق.',
    ],
    'training_assigned' => [
        'title' => 'تم تعيين تدريب',
        'message' => 'تم تعيين تدريب لك: :CourseName. يجب إكماله قبل :DueDate.',
    ],
    'time_off_requested' => [
        'title' => 'تم تقديم طلب إجازة',
        'message' => 'قدم السائق :driver_name طلب إجازة من :StartDate إلى :EndDate. يرجى المراجعة.',
    ],
    'resignation_requested' => [
        'title' => 'تم تقديم طلب استقالة',
        'message' => 'قدم السائق :driver_name طلب استقالة. يرجى المراجعة.',
    ],
    'emergency_requested' => [
        'title' => 'تم تقديم طلب إجازة طارئة',
        'message' => 'قدم السائق :driver_name طلب إجازة طارئة من :StartDate إلى :EndDate. يرجى المراجعة.',
    ],

    // Vehicle Notifications - إشعارات المركبات
    'vehicle_assigned' => [
        'title' => 'تم تعيين المركبة',
        'message' => 'تم تعيين المركبة :vehicle_name.',
    ],
    'vehicle_maintenance_due' => [
        'title' => 'صيانة المركبة مستحقة',
        'message' => 'صيانة المركبة :vehicle_name مستحقة في :due_date.',
    ],
    'vehicle_maintenance_completed' => [
        'title' => 'تم إكمال صيانة المركبة',
        'message' => 'تم إكمال صيانة المركبة :vehicle_name.',
    ],

    // User Management Notifications - إشعارات إدارة المستخدمين
    'user_created' => [
        'title' => 'تم إنشاء المستخدم',
        'message' => 'تم إنشاء مستخدم جديد :user_name.',
    ],
    'user_updated' => [
        'title' => 'تم تحديث المستخدم',
        'message' => 'تم تحديث تفاصيل المستخدم :user_name.',
    ],
    'user_activated' => [
        'title' => 'تم تفعيل المستخدم',
        'message' => 'تم تفعيل حساب المستخدم :user_name.',
    ],
    'user_deactivated' => [
        'title' => 'تم إلغاء تفعيل المستخدم',
        'message' => 'تم إلغاء تفعيل حساب المستخدم :user_name.',
    ],

    // Tenant Notifications - إشعارات المؤسسات
    'tenant_created' => [
        'title' => 'تم إنشاء المؤسسة',
        'message' => 'تم إنشاء مؤسسة جديدة :tenant_name.',
    ],
    'tenant_updated' => [
        'title' => 'تم تحديث المؤسسة',
        'message' => 'تم تحديث تفاصيل المؤسسة :tenant_name.',
    ],

    // Payment Notifications - إشعارات الدفع
    'payment_received' => [
        'title' => 'تم استلام الدفع',
        'message' => 'تم استلام دفعة بقيمة :amount.',
    ],
    'payment_failed' => [
        'title' => 'فشل الدفع',
        'message' => 'فشلت دفعة بقيمة :amount. يرجى المحاولة مرة أخرى.',
    ],

    // Policy & Miscellaneous - السياسات ومتنوعات
    'new_policy_update' => [
        'title' => 'تحديث سياسة جديد',
        'message' => 'تحديث سياسة جديد: :PolicyTitle. يرجى الاطلاع.',
    ],
    'holiday_celebration' => [
        'title' => 'احتفال عطلة',
        'message' => 'كل عام وأنتم بخير بمناسبة :Occasion.',
    ],
    'system_announcement' => [
        'title' => 'إعلان النظام',
        'message' => ':AnnouncementTitle: :AnnouncementBody',
    ],
    'system_update' => [
        'title' => 'تحديث النظام',
        'message' => 'تم تحديث النظام: :message',
    ],
];
