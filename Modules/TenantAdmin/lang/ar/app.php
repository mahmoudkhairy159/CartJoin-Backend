<?php

declare(strict_types=1);

return [
    'staff' => [
        'last-owner' => 'انقل الملكية قبل حذف أو تعطيل آخر مالك نشط.',
        'account-tenant-immutable' => 'أنشئ حساب موظف منفصل للمتجر الوجهة.',
        'single-owner' => 'اختر مالكًا واحدًا.',
        'owner-must-be-eligible' => 'اختر موظفًا نشطًا وغير محظور يتمتع بجميع صلاحيات المتجر.',
        'owner-role-protected' => 'انقل الملكية قبل تقليل صلاحيات دور المالك.',
        'ownership-transferred' => 'تم نقل ملكية المتجر.',
        'invitation-exists' => 'هناك دعوة معلقة تستخدم هذا البريد الإلكتروني أو رقم الهاتف.',
        'invitation-invalid' => 'هذه الدعوة غير متوفرة. اطلب دعوة جديدة من مدير المتجر.',
        'identity-exists' => 'هناك حساب موظف يستخدم هذا البريد الإلكتروني أو رقم الهاتف.',
        'identity-ambiguous' => 'تطابق بيانات الاتصال المقدمة حسابات موظفين مختلفة.',
        'invitation-revoked' => 'تم إلغاء دعوة الموظف.',
        'invitation-accepted' => 'تم قبول الدعوة. يمكنك الآن تسجيل الدخول.',
        'invitation-subject' => 'تمت دعوتك للانضمام إلى :tenant',
        'invitation-content' => 'دعاك :tenant للانضمام إلى فريقه. افتح الدعوة لاختيار كلمة المرور.',
        'invitation-open' => 'قبول الدعوة',
    ],

    'admin' => [
        'tenant_roles' => [
            'roles' => 'أدوار المتجر',
            'show' => 'عرض الأدوار',
            'create' => 'إنشاء دور للمتجر',
            'update' => 'تحديث دور المتجر',
            'destroy' => 'حذف دور المتجر',
        ],

        // رسائل CRUD المستخدمة من قبل TenantRoleController (مفاتيح kebab-case)
        'tenant-roles' => [
            'created-successfully' => 'تم إنشاء دور المتجر بنجاح',
            'updated-successfully' => 'تم تحديث دور المتجر بنجاح',
            'deleted-successfully' => 'تم حذف دور المتجر بنجاح',
            'created-failed' => 'تعذّر إنشاء دور المتجر',
            'updated-failed' => 'تعذّر تحديث دور المتجر',
            'deleted-failed' => 'تعذّر حذف دور المتجر',
        ],

        'tenant_admins' => [
            'tenant_admins' => 'مسؤولو المتاجر',
            'show' => 'عرض مسؤولي المتاجر',
            'create' => 'إنشاء مسؤول متجر',
            'update' => 'تحديث مسؤول متجر',
            'destroy' => 'حذف مسؤول متجر',
            'export' => 'تصدير مسؤولي المتاجر',
            'import' => 'استيراد مسؤولي المتاجر',
            'created-successfully' => 'تم إنشاء مسؤول المتجر بنجاح',
            'updated-successfully' => 'تم تحديث مسؤول المتجر بنجاح',
            'deleted-successfully' => 'تم حذف مسؤول المتجر بنجاح',
            'restored-successfully' => 'تمت استعادة مسؤول المتجر بنجاح',
            'created-failed' => 'تعذّر إنشاء مسؤول المتجر',
            'updated-failed' => 'تعذّر تحديث مسؤول المتجر',
            'deleted-failed' => 'تعذّر حذف مسؤول المتجر',
            'restored-failed' => 'تعذّر استعادة مسؤول المتجر',
        ],
    ],

    'tenant' => [
        'roles' => [
            'roles' => 'أدوار موظفي المتجر',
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
            'cannot-grant-all-permission-type' => 'لا يمكنك منح كل الصلاحيات لأن بعضها غير متاح لدورك.',
            'cannot-grant-permissions-beyond-grant' => 'لا يمكنك منح صلاحيات لا تملكها.',
            'privilege-actor-required' => 'يجب أن يسجّل مسؤول المتجر دخوله حتى يتمكّن من إنشاء دور أو تعديله.',
            'invalid-permissions-with-unknown' => 'الصلاحيات التالية غير معروفة: :keys',
            'invalid-permissions-with-non-string' => 'القيم التالية للصلاحيات غير صالحة: :values',
            'invalid-permissions-detailed' => 'قيم صلاحيات غير صالحة: :non_string. مفاتيح صلاحيات غير معروفة: :unknown',
        ],

        'tenant_admins' => [
            'tenant_admins' => 'موظفو المتجر',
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
            'created-failed' => 'تعذّر إنشاء الموظف',
            'updated-failed' => 'تعذّر تحديث الموظف',
            'deleted-failed' => 'تعذّر حذف الموظف',
            'deactivated-successfully' => 'تم تعطيل الموظف بنجاح',
            'deactivated-failed' => 'تعذّر تعطيل الموظف',
            'not-found' => 'الموظف غير موجود.',
        ],
    ],

    'import' => [
        'file' => 'ملف الاستيراد',
        'chunk_size' => 'حجم الدفعة',
        'invalid_file_type' => 'يُسمح فقط بملفات Excel و CSV.',
        'file_too_large' => 'يجب ألا يتجاوز حجم الملف 10 ميجابايت.',
        'failed_to_upload' => 'تعذّر تخزين الملف المرفوع.',
        'job_dispatched' => 'تم إرسال مهمة الاستيراد بنجاح.',
        'failed_to_start' => 'تعذّر بدء عملية الاستيراد.',
        'preview_completed' => 'اكتملت معاينة الاستيراد. لم يتم حفظ أي بيانات.',
        'preview_job_dispatched' => 'تمت جدولة مهمة معاينة الاستيراد بنجاح. ستبدأ المعالجة قريبًا.',
    ],

    'export' => [
        'no_tenant_admins_found' => 'لا يوجد مسؤولو متاجر يطابقون معايير البحث.',
        'failed_to_start' => 'تعذّر بدء عملية التصدير.',
        'job_dispatched' => 'تم إرسال مهمة التصدير بنجاح.',
        'job_status_retrieved' => 'تم جلب حالة مهمة التصدير.',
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
