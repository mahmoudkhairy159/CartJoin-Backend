<?php

declare(strict_types=1);

return [

    'admin' => [
        'vendor_admins' => [
            'vendor_admins' => 'مدراء الموردين',
            'show' => 'عرض مدراء الموردين',
            'create' => 'إنشاء مدير مورّد',
            'update' => 'تحديث مدير مورّد',
            'destroy' => 'حذف مدير مورّد',
            'export' => 'تصدير مدراء الموردين',
            'import' => 'استيراد مدراء الموردين',
            'created-successfully' => 'تم إنشاء مدير المورّد بنجاح',
            'updated-successfully' => 'تم تحديث مدير المورّد بنجاح',
            'deleted-successfully' => 'تم حذف مدير المورّد بنجاح',
            'is-active-updated-successfully' => 'تم تحديث حالة مدير المورّد بنجاح',
            'restored-successfully' => 'تم استعادة مدير المورّد بنجاح',
            'deactivated-failed' => 'فشل في تحديث حالة مدير المورّد',
            'created-failed' => 'فشل في إنشاء مدير المورّد',
            'updated-failed' => 'فشل في تحديث مدير المورّد',
            'deleted-failed' => 'فشل في حذف مدير المورّد',
            'not-found' => 'مدير المورّد غير موجود.',
        ],

        'vendor_roles' => [
            'vendor_roles' => 'أدوار الموردين',
            'show' => 'عرض أدوار الموردين',
            'create' => 'إنشاء دور مورّد',
            'update' => 'تحديث دور مورّد',
            'destroy' => 'حذف دور مورّد',
            'created-successfully' => 'تم إنشاء دور المورّد بنجاح',
            'updated-successfully' => 'تم تحديث دور المورّد بنجاح',
            'deleted-successfully' => 'تم حذف دور المورّد بنجاح',
            'created-failed' => 'فشل في إنشاء دور المورّد',
            'updated-failed' => 'فشل في تحديث دور المورّد',
            'deleted-failed' => 'فشل في حذف دور المورّد',
        ],
    ],

    'vendor' => [
        'my_vendor' => [
            'my_vendor' => 'ملف المورّد الخاص بي',
            'show' => 'عرض ملف المورّد الخاص بي',
            'update' => 'تحديث ملف المورّد الخاص بي',
        ],

        'vendor_staff' => [
            'vendor_staff' => 'موظفو المورّد',
            'show' => 'عرض الموظفين',
            'create' => 'إنشاء موظف',
            'update' => 'تحديث موظف',
            'destroy' => 'حذف موظف',
            'export' => 'تصدير الموظفين',
            'import' => 'استيراد الموظفين',
            'created-successfully' => 'تم إنشاء الموظف بنجاح',
            'updated-successfully' => 'تم تحديث الموظف بنجاح',
            'deleted-successfully' => 'تم حذف الموظف بنجاح',
            'deactivated-successfully' => 'تم تعطيل الموظف بنجاح',
            'restored-successfully' => 'تم استعادة الموظف بنجاح',
            'not-found' => 'الموظف غير موجود.',
        ],

        'vendor_roles' => [
            'vendor_roles' => 'أدوار الموردين',
            'show' => 'عرض الأدوار',
        ],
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
        'no_vendor_admins_found' => 'لم يتم العثور على أي مدراء موردين يطابقون المعايير المحددة.',
        'failed_to_start' => 'فشل في بدء عملية التصدير.',
    ],

];
