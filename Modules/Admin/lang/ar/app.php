<?php

declare(strict_types=1);

return [
    'admins' => [
        'admins' => 'المسؤولون',
        'show' => 'عرض المسؤولين',
        'create' => 'إنشاء مسؤول',
        'update' => 'تحديث مسؤول',
        'destroy' => 'حذف مسؤول',
        'export' => 'تصدير المسؤولين',
        'import' => 'استيراد المسؤولين',
        'created-successfully' => 'تم إنشاء المسؤول بنجاح',
        'updated-successfully' => 'تم تحديث المسؤول بنجاح',
        'deleted-successfully' => 'تم حذف المسؤول بنجاح',
        'deactivated-successfully' => 'تم تعطيل المسؤول بنجاح',
        'deactivated-failed' => 'فشل تعطيل المسؤول',
        'is-active-updated-successfully' => 'تم تحديث حالة نشاط المسؤول بنجاح',
        'not-found' => 'لم يتم العثور على المسؤول',
    ],
    'import' => [
        'file' => 'ملف الاستيراد',
        'chunk_size' => 'حجم الدفعة',
        'invalid_file_type' => 'يُسمح فقط بملفات Excel و CSV.',
        'file_too_large' => 'يجب ألا يتجاوز حجم الملف 10 ميجابايت.',
        'failed_to_upload' => 'فشل في تخزين الملف المرفوع.',
        'job_dispatched' => 'تم إرسال مهمة الاستيراد بنجاح.',
        'failed_to_start' => 'فشل في بدء عملية الاستيراد.',
        'preview_completed' => 'اكتملت معاينة الاستيراد. لم يتم حفظ أي بيانات.',
    ],
    'export' => [
        'no_admins_found' => 'لم يتم العثور على أي مسؤولين يطابقون المعايير المحددة.',
        'failed_to_start' => 'فشل في بدء عملية التصدير.',
    ],
    'roles' => [
        'roles' => 'الأدوار',
        'show' => 'عرض الأدوار',
        'create' => 'إنشاء دور',
        'update' => 'تحديث دور',
        'destroy' => 'حذف دور',
        'created-successfully' => 'تم إنشاء الدور بنجاح',
        'updated-successfully' => 'تم تحديث الدور بنجاح',
        'deleted-successfully' => 'تم حذف الدور بنجاح',
        'created-failed' => 'فشل في إنشاء الدور',
        'updated-failed' => 'فشل في تحديث الدور',
        'deleted-failed' => 'فشل في حذف الدور',
        'not-found' => 'الدور غير موجود',
        'cannot-delete-super-admin' => 'لا يمكنك حذف دور المسؤول الأعلى.',
    ],
];
