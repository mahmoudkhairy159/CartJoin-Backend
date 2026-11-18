<?php

declare(strict_types=1);

return [
    'booking-closed' => 'غادرت هذه الشحنة أو أُلغي طلبها. استخدم الملصق الموجود؛ لا يسمح بحجز جديد لدى الناقل.',    'vendor-label-policy-updated' => 'تم تحديث سياسة ملصقات البائعين مع الاحتفاظ بتاريخ الشحنات.',
    'vendor-label-policy-permission' => 'إدارة سياسة إنشاء ملصقات البائعين',
    'label-has-evidence' => 'يعتمد سجل التتبع على هذا الملصق. احتفظ به ضمن تاريخ الشحنة.',
    'manual-label-required' => 'ارفع ملف الملصق لهذا المزود اليدوي.',
    'provider-has-evidence' => 'لدى هذا المزود سجل تتبع. عطّله بدلاً من حذف سجله.',
    'carrier-review-required' => 'تحتاج نتيجة حجز الناقل إلى مراجعة. تحقق من الحجوزات القائمة قبل إعادة المحاولة؛ لم يسجل نجاح يدوي.',
    'test-unavailable' => 'ناقل الاختبار معطل أو غير متاح في هذه البيئة.',
    'webhook-invalid' => 'حدث ناقل أو توقيت أو دليل إعادة محاولة غير صالح.',
    'admin' => [
        'shipping_providers' => [
            'shipping_providers' => 'مزودو الشحن',
            'show' => 'عرض مزودي الشحن',
            'create' => 'إنشاء مزودي الشحن',
            'update' => 'تحديث مزودي الشحن',
            'destroy' => 'حذف مزودي الشحن',
            'created-successfully' => 'تم إنشاء مزود الشحن بنجاح.',
            'updated-successfully' => 'تم تحديث مزود الشحن بنجاح.',
            'deleted-successfully' => 'تم حذف مزود الشحن بنجاح.',
        ],
    ],
    'tenant' => [
        'shipping_providers' => [
            'shipping_providers' => 'مزودو الشحن',
            'show' => 'عرض مزودي الشحن',
            'enable' => 'تفعيل/تعطيل مزودي الشحن',
            'credentials' => 'إدارة بيانات اعتماد مزود الشحن',
            'destroy' => 'إزالة مزودي الشحن',
            'created-successfully' => 'تم تفعيل مزود الشحن بنجاح.',
            'updated-successfully' => 'تم تحديث مزود الشحن بنجاح.',
            'detached-successfully' => 'تمت إزالة مزود الشحن بنجاح.',
            'already-enabled' => 'مزود الشحن هذا مفعّل بالفعل لمستأجرك.',
            'not-enabled' => 'مزود الشحن هذا غير مفعّل لمستأجرك.',
            'credentials-updated' => 'تم تحديث بيانات اعتماد مزود الشحن بنجاح.',
            'activated-successfully' => 'تم تفعيل مزود الشحن.',
            'deactivated-successfully' => 'تم تعطيل مزود الشحن.',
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
            'labels' => 'ملصقات الشحن',
            'show' => 'عرض ملصقات الشحن',
            'create' => 'رفع ملصقات الشحن',
            'destroy' => 'حذف ملصقات الشحن',
            'created-successfully' => 'تم رفع ملصق الشحن بنجاح.',
            'deleted-successfully' => 'تم حذف ملصق الشحن بنجاح.',
        ],
    ],
    'tracking' => [
        'not-found' => 'الشحنة غير موجودة.',
        'no-events' => 'لا توجد أحداث تتبع لهذه الشحنة.',
    ],
    'webhook' => [
        'accepted' => 'تم قبول حمولة الويبهوك.',
        'duplicate' => 'تم تجاهل حمولة الويبهوك المكررة.',
        'id-missing' => 'يلزم وجود ترويسة X-Webhook-Id.',
        'tenant-missing' => 'يجب أن تتضمن حمولة الويبهوك tenant_id.',
        'signature-invalid' => 'فشل التحقق من توقيع الويبهوك.',
        'provider-unknown' => 'رمز مزود الشحن غير معروف.',
    ],
    'carrier' => [
        'unavailable' => 'لا يوجد تعريف سائق الناقل لهذا المزود.',
    ],
    'vendor' => [
        'labels' => [
            'labels' => 'ملصقات الشحن',
            'show' => 'عرض ملصقات الشحن',
            'create' => 'شراء ملصقات الشحن',
            'created-successfully' => 'تم إنشاء ملصق الشحن بنجاح.',
            'not-found' => 'ملصق الشحن غير موجود.',
            'purchase-disabled' => 'شراء ملصق البائع غير مفعّل لمزود الشحن هذا.',
        ],
    ],
];
