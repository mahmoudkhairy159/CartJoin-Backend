<?php

declare(strict_types=1);

return [
    'countries' => [
        'countries' => 'الدول',
        'show' => 'عرض الدول',
        'export' => 'تصدير الدول',
        'create' => 'إنشاء دولة',
        'update' => 'تحديث دولة',
        'destroy' => 'تدمير دولة',
        'created-successfully' => 'تم إنشاء الدولة بنجاح',
        'updated-successfully' => 'تم تحديث الدولة بنجاح',
        'deleted-successfully' => 'تم حذف الدولة بنجاح',
        'is-active-updated-successfully' => 'تم تحديث حالة الدولة بنجاح',
        'created-failed' => 'فشل إنشاء الدولة',
        'updated-failed' => 'فشل تحديث الدولة',
        'deleted-failed' => 'فشل حذف الدولة',
        'not-found' => 'الدولة غير موجودة',
    ],
    'states' => [
        'states' => 'المناطق',
        'show' => 'عرض المناطق',
        'export' => 'تصدير المناطق',
        'create' => 'إنشاء منطقة',
        'update' => 'تحديث منطقة',
        'destroy' => 'تدمير منطقة',
        'created-successfully' => 'تم إنشاء المنطقة بنجاح',
        'updated-successfully' => 'تم تحديث المنطقة بنجاح',
        'deleted-successfully' => 'تم حذف المنطقة بنجاح',
        'is-active-updated-successfully' => 'تم تحديث حالة المنطقة بنجاح',
        'created-failed' => 'فشل إنشاء المنطقة',
        'updated-failed' => 'فشل تحديث المنطقة',
        'deleted-failed' => 'فشل حذف المنطقة',
        'not-found' => 'المنطقة غير موجودة',
    ],
    'cities' => [
        'cities' => 'المدن',
        'show' => 'عرض المدن',
        'export' => 'تصدير المدن',
        'create' => 'إنشاء مدينة',
        'update' => 'تحديث مدينة',
        'destroy' => 'تدمير مدينة',
        'created-successfully' => 'تم إنشاء المدينة بنجاح',
        'updated-successfully' => 'تم تحديث المدينة بنجاح',
        'deleted-successfully' => 'تم حذف المدينة بنجاح',
        'is-active-updated-successfully' => 'تم تحديث حالة المدينة بنجاح',
        'created-failed' => 'فشل إنشاء المدينة',
        'updated-failed' => 'فشل تحديث المدينة',
        'deleted-failed' => 'فشل حذف المدينة',
        'not-found' => 'المدينة غير موجودة',
    ],
    'export' => [
        'no_countries_found' => 'لم يتم العثور على دول تطابق المعايير المحددة.',
        'no_states_found' => 'لم يتم العثور على مناطق تطابق المعايير المحددة.',
        'no_cities_found' => 'لم يتم العثور على مدن تطابق المعايير المحددة.',
        'failed_to_start' => 'فشل بدء عملية التصدير.',
    ],

    // مفاتيح كتالوج الصلاحيات لواجهة المستأجر (config/tenant_acl.php).
    'tenant-acl' => [
        'countries' => [
            'countries' => 'الدول',
            'show' => 'عرض الدول',
        ],
        'states' => [
            'states' => 'المناطق',
            'show' => 'عرض المناطق',
        ],
        'cities' => [
            'cities' => 'المدن',
            'show' => 'عرض المدن',
        ],
    ],

    // مفاتيح كتالوج الصلاحيات لواجهة البائع (config/vendor_acl.php).
    'vendor-acl' => [
        'countries' => [
            'countries' => 'الدول',
            'show' => 'عرض الدول',
        ],
        'states' => [
            'states' => 'المناطق',
            'show' => 'عرض المناطق',
        ],
        'cities' => [
            'cities' => 'المدن',
            'show' => 'عرض المدن',
        ],
    ],
];
