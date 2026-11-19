<?php

declare(strict_types=1);

return [
    'booking-closed' => 'تم تسليم هذه الشحنة لشركة الشحن أو أُلغي طلبها. استخدم بوليصة الشحن الحالية، فلا يمكن حجز شحنة جديدة.',    'vendor-label-policy-updated' => 'تم تحديث سياسة بوالص الشحن للبائعين مع الاحتفاظ بتاريخ الشحنات.',
    'vendor-label-policy-permission' => 'إدارة سياسة إنشاء بوالص الشحن للبائعين',
    'label-has-evidence' => 'تتضمن بوليصة الشحن بيانات يعتمد عليها التتبع. احتفظ بها ضمن سجل الشحنة.',
    'manual-label-required' => 'ارفع ملف بوليصة الشحن لهذه الشركة المسجّلة يدويًا.',
    'provider-has-evidence' => 'لشركة الشحن هذه سجل تتبع. عطّلها مع الاحتفاظ بالسجل.',
    'provider-has-bosta-evidence' => 'لشركة الشحن هذه سجلات حجز أو مطابقة محفوظة لدى بوسطة. عطّل الشركة للاحتفاظ بهذه السجلات.',
    'provider-code-has-bosta-evidence' => 'احتفظ برمز شركة الشحن لضمان الوصول إلى سجلات الحجز والمطابقة الحالية لدى بوسطة.',
    'account-has-bosta-evidence' => 'لحساب شركة الشحن هذا سجلات حجز أو مطابقة محفوظة لدى بوسطة. عطّل الحساب للاحتفاظ بهذه السجلات.',
    'carrier-review-required' => 'راجع نتيجة الحجز لدى شركة الشحن وتأكد من الحجوزات الحالية قبل المحاولة مرة أخرى. لم يُسجّل الحجز يدويًا كحجز ناجح.',
    'test-unavailable' => 'شركة الشحن التجريبية معطّلة أو غير متاحة في هذه البيئة.',
    'webhook-invalid' => 'بيانات إشعار شركة الشحن غير صالحة. راجع الحدث ووقت تسجيله وبيانات إعادة المحاولة.',
    'admin' => [
        'shipping_providers' => [
            'shipping_providers' => 'شركات الشحن',
            'show' => 'عرض شركات الشحن',
            'create' => 'إنشاء شركات الشحن',
            'update' => 'تحديث شركات الشحن',
            'destroy' => 'حذف شركات الشحن',
            'created-successfully' => 'تم إنشاء شركة الشحن بنجاح.',
            'updated-successfully' => 'تم تحديث شركة الشحن بنجاح.',
            'deleted-successfully' => 'تم حذف شركة الشحن بنجاح.',
        ],
    ],
    'tenant' => [
        'shipping_providers' => [
            'shipping_providers' => 'شركات الشحن',
            'show' => 'عرض شركات الشحن',
            'enable' => 'تفعيل/تعطيل شركات الشحن',
            'credentials' => 'إدارة بيانات اعتماد شركة الشحن',
            'destroy' => 'إزالة شركات الشحن',
            'created-successfully' => 'تم تفعيل شركة الشحن بنجاح.',
            'updated-successfully' => 'تم تحديث شركة الشحن بنجاح.',
            'detached-successfully' => 'تمت إزالة شركة الشحن بنجاح.',
            'already-enabled' => 'شركة الشحن هذه مفعّلة بالفعل في متجرك.',
            'not-enabled' => 'شركة الشحن هذه غير مفعّلة في متجرك.',
            'credentials-updated' => 'تم تحديث بيانات اعتماد شركة الشحن بنجاح.',
            'activated-successfully' => 'تم تفعيل شركة الشحن.',
            'deactivated-successfully' => 'تم تعطيل شركة الشحن.',
        ],
        'rate_quotes' => [
            'rate_quotes' => 'تسعيرة الشحن',
            'show' => 'عرض تسعيرة الشحن',
            'create' => 'إنشاء تسعيرة الشحن',
            'destroy' => 'حذف تسعيرة الشحن',
            'created-successfully' => 'تم إنشاء التسعيرة بنجاح.',
            'updated-successfully' => 'تم تحديث التسعيرة بنجاح.',
            'deleted-successfully' => 'تم حذف التسعيرة بنجاح.',
        ],
        'labels' => [
            'labels' => 'بوالص الشحن',
            'show' => 'عرض بوالص الشحن',
            'create' => 'رفع بوالص الشحن',
            'destroy' => 'حذف بوالص الشحن',
            'created-successfully' => 'تم رفع بوليصة الشحن بنجاح.',
            'deleted-successfully' => 'تم حذف بوليصة الشحن بنجاح.',
        ],
    ],
    'tracking' => [
        'not-found' => 'الشحنة غير موجودة.',
        'no-events' => 'لا توجد أحداث تتبع لهذه الشحنة.',
    ],
    'webhook' => [
        'accepted' => 'تم قبول بيانات Webhook.',
        'duplicate' => 'تم تجاهل بيانات Webhook المكررة.',
        'id-missing' => 'يلزم وجود ترويسة X-Webhook-Id.',
        'tenant-missing' => 'يجب أن تتضمن بيانات Webhook tenant_id.',
        'signature-invalid' => 'فشل التحقق من توقيع Webhook.',
        'provider-unknown' => 'رمز شركة الشحن غير معروف.',
    ],
    'carrier' => [
        'unavailable' => 'لم يتم إعداد الربط مع شركة الشحن هذه.',
    ],
    'vendor' => [
        'labels' => [
            'labels' => 'بوالص الشحن',
            'show' => 'عرض بوالص الشحن',
            'create' => 'شراء بوالص الشحن',
            'created-successfully' => 'تم إنشاء بوليصة الشحن بنجاح.',
            'not-found' => 'بوليصة الشحن غير موجودة.',
            'purchase-disabled' => 'شراء بوالص الشحن للبائعين غير متاح لدى شركة الشحن هذه.',
        ],
    ],
];
