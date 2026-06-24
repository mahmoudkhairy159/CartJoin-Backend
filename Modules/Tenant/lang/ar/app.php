<?php

declare(strict_types=1);

return [

    'admin' => [
        'tenants' => [
            'tenants' => 'المستأجرون',
            'show' => 'عرض المستأجرين',
            'create' => 'إنشاء مستأجر',
            'update' => 'تحديث مستأجر',
            'destroy' => 'إتلاف مستأجر',
            'export' => 'تصدير المستأجرين',
            'created-successfully' => 'تم إنشاء المستأجر بنجاح',
            'updated-successfully' => 'تم تحديث المستأجر بنجاح',
            'deleted-successfully' => 'تم حذف المستأجر بنجاح',
            'is-active-updated-successfully' => 'تم تحديث حالة نشاط المستأجر بنجاح',
            'is-active-updated-failed' => 'فشل في تحديث حالة نشاط المستأجر',
        ],

        'tenant_roles' => [
            'roles' => 'أدوار المستأجر',
            'show' => 'عرض الأدوار',
            'create' => 'إنشاء دور للمستأجر',
            'update' => 'تحديث دور المستأجر',
            'destroy' => 'حذف دور المستأجر',
        ],

        // رسائل CRUD المستخدمة من قبل TenantRoleController (مفاتيح kebab-case)
        'tenant-roles' => [
            'created-successfully' => 'تم إنشاء دور المستأجر بنجاح',
            'updated-successfully' => 'تم تحديث دور المستأجر بنجاح',
            'deleted-successfully' => 'تم حذف دور المستأجر بنجاح',
            'created-failed' => 'فشل في إنشاء دور المستأجر',
            'updated-failed' => 'فشل في تحديث دور المستأجر',
            'deleted-failed' => 'فشل في حذف دور المستأجر',
        ],

        'tenant_admins' => [
            'tenant_admins' => 'مدراء المستأجرين',
            'show' => 'عرض مدراء المستأجرين',
            'create' => 'إنشاء مدير مستأجر',
            'update' => 'تحديث مدير مستأجر',
            'destroy' => 'حذف مدير مستأجر',
            'export' => 'تصدير مدراء المستأجرين',
            'created-successfully' => 'تم إنشاء مدير المستأجر بنجاح',
            'updated-successfully' => 'تم تحديث مدير المستأجر بنجاح',
            'deleted-successfully' => 'تم حذف مدير المستأجر بنجاح',
            'restored-successfully' => 'تم استعادة مدير المستأجر بنجاح',
            'created-failed' => 'فشل في إنشاء مدير المستأجر',
            'updated-failed' => 'فشل في تحديث مدير المستأجر',
            'deleted-failed' => 'فشل في حذف مدير المستأجر',
            'restored-failed' => 'فشل في استعادة مدير المستأجر',
        ],

        'tenant_branches' => [
            'created-successfully' => 'تم إنشاء فرع المستأجر بنجاح',
            'updated-successfully' => 'تم تحديث فرع المستأجر بنجاح',
            'deleted-successfully' => 'تم حذف فرع المستأجر بنجاح',
            'created-failed' => 'فشل في إنشاء فرع المستأجر',
            'updated-failed' => 'فشل في تحديث فرع المستأجر',
            'deleted-failed' => 'فشل في حذف فرع المستأجر',
            'validation' => [
                'name-already-exists' => "اسم الفرع ':name' موجود بالفعل لهذا المستأجر.",
            ],
        ],
    ],

    'tenant' => [
        'my-tenant-management' => [
            'my-tenant-management' => 'إدارة بيانات المستأجر',
            'show' => 'عرض المعلومات',
            'store' => 'إنشاء فرع',
            'update' => 'تحديث المعلومات',
            'update-working-hours' => 'تحديث ساعات العمل',
            'update-owners' => 'تحديث الملاك',
            'destroy' => 'حذف فرع',
        ],
        'roles' => [
            'roles' => 'أدوار موظفي المستأجر',
            'show' => 'عرض الأدوار',
        ],
        'tenant-roles' => [
            'show' => 'عرض الأدوار',
        ],

        'tenant_admins' => [
            'tenant_admins' => 'موظفو المستأجر',
            'show' => 'عرض الموظفين',
            'create' => 'إنشاء موظف',
            'update' => 'تحديث موظف',
            'destroy' => 'حذف موظف',
            'export' => 'تصدير الموظفين',
        ],

        'notifications' => [
            'settings-retrieved' => 'تم استرجاع إعدادات الإشعارات بنجاح',
            'settings-updated' => 'تم تحديث إعدادات الإشعارات بنجاح',
        ],

        'tenants' => [
            'updated-successfully' => 'تم تحديث المستأجر بنجاح',
            'updated-failed' => 'فشل في تحديث المستأجر',
        ],

        'tenant_branches' => [
            'created-successfully' => 'تم إنشاء فرع المستأجر بنجاح',
            'updated-successfully' => 'تم تحديث فرع المستأجر بنجاح',
            'deleted-successfully' => 'تم حذف فرع المستأجر بنجاح',
            'created-failed' => 'فشل في إنشاء فرع المستأجر',
            'updated-failed' => 'فشل في تحديث فرع المستأجر',
            'deleted-failed' => 'فشل في حذف فرع المستأجر',
        ],

        'tenant_users' => [
            'created-successfully' => 'تم إنشاء الموظف بنجاح',
            'updated-successfully' => 'تم تحديث الموظف بنجاح',
            'deleted-successfully' => 'تم حذف الموظف بنجاح',
            'created-failed' => 'فشل في إنشاء الموظف',
            'updated-failed' => 'فشل في تحديث الموظف',
            'deleted-failed' => 'فشل في حذف الموظف',
            'deactivated-successfully' => 'تم تعطيل الموظف بنجاح',
            'deactivated-failed' => 'فشل في تعطيل الموظف',
            'not-found' => 'الموظف غير موجود.',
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
        'no_tenants_found' => 'لم يتم العثور على أي مستأجرين يطابقون المعايير المحددة.',
        'no_tenant_admins_found' => 'لم يتم العثور على أي مدراء مستأجرين يطابقون المعايير المحددة.',
        'no_tenant_branches_found' => 'لم يتم العثور على أي فروع مستأجرين تطابق المعايير المحددة.',
        'failed_to_start' => 'فشل في بدء عملية التصدير.',
    ],

];
