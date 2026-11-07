<?php

declare(strict_types=1);

return [

    'platform-settings' => [
        'updated-successfully' => 'تم تحديث إعدادات المنصة بنجاح',
        'updated-failed' => 'فشل تحديث إعدادات المنصة',
    ],

    'tenant-settings' => [
        'updated-successfully' => 'تم تحديث إعدادات المستأجر بنجاح',
        'updated-failed' => 'فشل تحديث إعدادات المستأجر',
        'imported-successfully' => 'تم استيراد إعدادات المستأجر بنجاح',
        'imported-failed' => 'فشل استيراد إعدادات المستأجر',
    ],

    'feature-flags' => [
        'updated-successfully' => 'تم تحديث خاصية التفعيل بنجاح',
        'updated-failed' => 'فشل تحديث خاصية التفعيل',
    ],

    'validation' => [
        'invalid-payment-providers' => 'استخدم قائمة بمزودي الدفع المدعومين مفصولة بفواصل (:providers)، أو اترك الحقل فارغاً.',
        'unknown-key' => 'مفتاح الإعداد ":key" غير مسجل.',
        'unknown-flag' => 'خاصية التفعيل ":key" غير مسجلة.',
        'not-tenant-writable' => 'الإعداد ":key" يمكن تغييره من قبل مدير المنصة فقط.',
        'empty-payload' => 'يجب إرسال إعداد واحد على الأقل.',
        'import-ambiguous-source' => 'أرسل "settings" أو "source_tenant_id" وليس كليهما.',
        'import-version-unsupported' => 'إصدار البيانات :version أحدث من الإصدار المدعوم :supported.',
        'shipping-origin-incomplete' => 'يجب إرسال مصدر الشحن كاملاً: الدولة والمحافظة والمدينة.',
        'shipping-origin-orphan' => 'يجب مسح محافظة ومدينة مصدر الشحن مع الدولة معاً.',
        'state-not-in-country' => 'المحافظة المختارة لا تتبع الدولة المختارة.',
        'city-not-in-state' => 'المدينة المختارة لا تتبع المحافظة المختارة.',
        'city-not-in-country' => 'المدينة المختارة لا تتبع الدولة المختارة.',
    ],

    'acl' => [
        'platform-settings' => [
            'platform-settings' => 'إعدادات المنصة',
            'show' => 'عرض إعدادات المنصة',
            'manage' => 'إدارة إعدادات المنصة',
        ],
        'tenant-settings' => [
            'tenant-settings' => 'إعدادات المستأجرين',
            'show' => 'عرض إعدادات المستأجرين',
            'manage' => 'إدارة إعدادات المستأجرين',
            'export' => 'تصدير إعدادات المستأجرين',
            'import' => 'استيراد إعدادات المستأجرين',
        ],
        'feature-flags' => [
            'feature-flags' => 'خصائص التفعيل',
            'show' => 'عرض خصائص التفعيل',
            'manage' => 'إدارة خصائص التفعيل',
        ],
    ],

    'tenant-acl' => [
        'settings' => [
            'settings' => 'الإعدادات',
            'show' => 'عرض إعداداتي',
            'manage' => 'إدارة إعداداتي',
            'export' => 'تصدير إعداداتي',
        ],
    ],

    'vendor-acl' => [
        'settings' => [
            'settings' => 'الإعدادات',
            'show' => 'عرض شروط المستأجر الخاصة بي',
        ],
    ],

];
