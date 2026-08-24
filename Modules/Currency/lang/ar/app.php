<?php

declare(strict_types=1);

return [

    'admin' => [
        'currencies' => [
            'currencies' => 'العملات',
            'show' => 'عرض العملات',
            'create' => 'إنشاء عملة',
            'update' => 'تحديث عملة',
            'destroy' => 'حذف عملة',
            'created-successfully' => 'تم إنشاء العملة بنجاح',
            'updated-successfully' => 'تم تحديث العملة بنجاح',
            'deleted-successfully' => 'تم حذف العملة بنجاح',
            'activated-successfully' => 'تم تفعيل العملة بنجاح',
            'deactivated-successfully' => 'تم إلغاء تفعيل العملة بنجاح',
            'created-failed' => 'فشل إنشاء العملة',
            'updated-failed' => 'فشل تحديث العملة',
            'deleted-failed' => 'فشل حذف العملة',
            'cannot-delete-in-use' => 'لا يمكن حذف هذه العملة لأنها مرتبطة بـ :count سجل (إعدادات متاجر، دول، طلبات، أو بيانات مالية أخرى). قم بإلغاء تفعيلها بدلاً من ذلك.',
            'not-found' => 'العملة غير موجودة.',
        ],
    ],

    'tenant' => [
        'currencies' => [
            'currencies' => 'العملات',
            'show' => 'عرض العملات',
            'not-found' => 'العملة غير موجودة.',
        ],
    ],

    'vendor' => [
        'currencies' => [
            'currencies' => 'العملات',
            'show' => 'عرض العملات',
            'not-found' => 'العملة غير موجودة.',
        ],
    ],

];
