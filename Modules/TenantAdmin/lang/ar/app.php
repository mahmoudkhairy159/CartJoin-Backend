<?php

declare(strict_types=1);

return [

    'admin' => [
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
            'import' => 'استيراد مدراء المستأجرين',
            'created-successfully' => 'تم إنشاء مدير المستأجر بنجاح',
            'updated-successfully' => 'تم تحديث مدير المستأجر بنجاح',
            'deleted-successfully' => 'تم حذف مدير المستأجر بنجاح',
            'restored-successfully' => 'تم استعادة مدير المستأجر بنجاح',
            'created-failed' => 'فشل في إنشاء مدير المستأجر',
            'updated-failed' => 'فشل في تحديث مدير المستأجر',
            'deleted-failed' => 'فشل في حذف مدير المستأجر',
            'restored-failed' => 'فشل في استعادة مدير المستأجر',
        ],
    ],

    'tenant' => [
        'roles' => [
            'roles' => 'أدوار موظفي المستأجر',
            'show' => 'عرض الأدوار',
        ],
        // GAP-001: يمكن لمالك/مدير المستأجر إنشاء وإدارة أدواره الخاصة.
        'tenant-roles' => [
            'show' => 'عرض الأدوار',
            'create' => 'إنشاء دور',
            'update' => 'تحديث دور',
            'destroy' => 'حذف دور',
            'created-successfully' => 'تم إنشاء الدور بنجاح',
            'updated-successfully' => 'تم تحديث الدور بنجاح',
            'deleted-successfully' => 'تم حذف الدور بنجاح',
            'cannot-delete-in-use' => 'لا يزال هذا الدور مسندًا إلى :count موظف ولا يمكن حذفه.',
            'cannot-grant-all-permission-type' => 'لا يمكنك منح نوع "جميع الصلاحيات" — فهو يتجاوز سقف صلاحياتك الخاصة.',
            'cannot-grant-permissions-beyond-grant' => 'لا يمكنك منح صلاحيات لا تملكها أنت نفسك.',
            'privilege-actor-required' => 'يلزم وجود مدير مستأجر مصادق عليه لإنشاء أو تحديث دور.',
            'invalid-permissions-with-unknown' => 'الصلاحيات التالية غير معروفة: :keys',
            'invalid-permissions-with-non-string' => 'القيم التالية للصلاحيات غير صالحة: :values',
            'invalid-permissions-detailed' => 'قيم صلاحيات غير صالحة: :non_string. مفاتيح صلاحيات غير معروفة: :unknown',
        ],

        'tenant_admins' => [
            'tenant_admins' => 'موظفو المستأجر',
            'show' => 'عرض الموظفين',
            'create' => 'إنشاء موظف',
            'update' => 'تحديث موظف',
            'destroy' => 'حذف موظف',
            'export' => 'تصدير الموظفين',
            'import' => 'استيراد الموظفين',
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
        'preview_job_dispatched' => 'تم جدولة مهمة معاينة الاستيراد بنجاح. ستبدأ المعالجة قريباً.',
    ],

    'export' => [
        'no_tenant_admins_found' => 'لم يتم العثور على أي مدراء مستأجرين يطابقون المعايير المحددة.',
        'failed_to_start' => 'فشل في بدء عملية التصدير.',
        'job_dispatched' => 'تم إرسال مهمة التصدير بنجاح.',
        'job_status_retrieved' => 'تم استرجاع حالة مهمة التصدير.',
        'job_not_ready' => 'لم تنتهِ مهمة التصدير من المعالجة بعد.',
        'job_expired' => 'لم تعد نتيجة مهمة التصدير متاحة.',
    ],

    'validation' => [
        'tenant_admin_profile' => [
            'admin_id' => [
                'required' => 'معرّف المدير مطلوب',
                'exists' => 'المدير المحدد غير موجود',
            ],
            'preferred_locale' => [
                'string' => 'يجب أن تكون اللغة المفضلة نصًا',
                'max' => 'لا يمكن أن تتجاوز اللغة المفضلة 10 أحرف',
            ],
            'bio' => [
                'string' => 'يجب أن تكون النبذة نصًا',
                'max' => 'لا يمكن أن تتجاوز النبذة 1000 حرف',
            ],
            'preferences' => [
                'array' => 'يجب أن تكون التفضيلات مصفوفة',
            ],
            'additional_information' => [
                'array' => 'يجب أن تكون المعلومات الإضافية مصفوفة',
            ],
            'date_of_birth' => [
                'date' => 'يجب أن يكون تاريخ الميلاد تاريخًا صالحًا',
                'before' => 'يجب أن يكون تاريخ الميلاد قبل اليوم',
            ],
            'gender' => [
                'integer' => 'يجب أن يكون الجنس قيمة صحيحة صالحة (1=ذكر، 2=أنثى، 3=آخر)',
                'enum' => 'يجب أن يكون الجنس قيمة صحيحة صالحة (1=ذكر، 2=أنثى، 3=آخر)',
            ],
            'nationality' => [
                'string' => 'يجب أن تكون الجنسية نصًا',
                'max' => 'لا يمكن أن تتجاوز الجنسية 100 حرف',
            ],
            'national_id' => [
                'string' => 'يجب أن يكون الرقم الوطني نصًا',
                'max' => 'لا يمكن أن يتجاوز الرقم الوطني 50 حرفًا',
            ],
        ],
    ],

];
