<?php

declare(strict_types=1);

return [
    'revisions' => [
        'invalid' => 'أرسل رقم مراجعة صالحًا للإعدادات.',
        'conflict' => 'تغيّرت هذه الإعدادات. أعد التحميل لمراجعة أحدث القيم قبل الحفظ مجددًا.',
        'cannot-restore' => 'لا يحتوي هذا التغيير على إعدادات يمكن استعادتها هنا.',
        'restored' => 'تمت استعادة الإعدادات السابقة.',
    ],

    'platform-settings' => [
        'updated-successfully' => 'تم تحديث إعدادات المنصة بنجاح',
        'updated-failed' => 'فشل تحديث إعدادات المنصة',
    ],

    'tenant-settings' => [
        'updated-successfully' => 'تم تحديث إعدادات المتجر بنجاح',
        'updated-failed' => 'فشل تحديث إعدادات المتجر',
        'imported-successfully' => 'تم استيراد إعدادات المتجر بنجاح',
        'imported-failed' => 'فشل استيراد إعدادات المتجر',
    ],

    'feature-flags' => [
        'updated-successfully' => 'تم تحديث خاصية التفعيل بنجاح',
        'updated-failed' => 'فشل تحديث خاصية التفعيل',
    ],

    'validation' => [
        'ambiguous-flag-scope' => 'حدّد المنصة أو المتجر عند تحديث خيار تفعيل الميزة.',
        'invalid-payment-providers' => 'أدخل أسماء مزوّدي الدفع المدعومين (:providers) مفصولة بفواصل، أو اترك الحقل فارغًا.',
        'unknown-key' => 'مفتاح الإعداد ":key" غير مسجل.',
        'unknown-flag' => 'خاصية التفعيل ":key" غير مسجلة.',
        'not-tenant-writable' => 'الإعداد ":key" يمكن تغييره من قبل مدير المنصة فقط.',
        'empty-payload' => 'يجب إرسال إعداد واحد على الأقل.',
        'import-ambiguous-source' => 'أرسل "settings" أو "source_tenant_id" وليس كليهما.',
        'import-version-unsupported' => 'إصدار البيانات :version أحدث من الإصدار المدعوم :supported.',
        'shipping-origin-incomplete' => 'حدّد دولة الشحن والمحافظة والمدينة معًا.',
        'shipping-origin-orphan' => 'أزل المحافظة والمدينة مع الدولة من عنوان الشحن.',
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
            'tenant-settings' => 'إعدادات المتاجر',
            'show' => 'عرض إعدادات المتاجر',
            'manage' => 'إدارة إعدادات المتاجر',
            'export' => 'تصدير إعدادات المتاجر',
            'import' => 'استيراد إعدادات المتاجر',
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
            'show' => 'عرض شروط المتجر الخاصة بي',
        ],
    ],

];
