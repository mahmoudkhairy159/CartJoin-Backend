<?php

declare(strict_types=1);

return [

    'admin' => [
        'vendor_admins' => [
            'vendor_admins' => 'مسؤولو البائعين',
            'show' => 'عرض مسؤولي البائعين',
            'create' => 'إنشاء مدير مورّد',
            'update' => 'تحديث مدير مورّد',
            'destroy' => 'حذف مدير مورّد',
            'export' => 'تصدير مسؤولي البائعين',
            'import' => 'استيراد مسؤولي البائعين',
            'created-successfully' => 'تم إنشاء مسؤول البائع بنجاح',
            'updated-successfully' => 'تم تحديث مسؤول البائع بنجاح',
            'deleted-successfully' => 'تم حذف مسؤول البائع بنجاح',
            'is-active-updated-successfully' => 'تم تحديث حالة مسؤول البائع بنجاح',
            'restored-successfully' => 'تمت استعادة مسؤول البائع بنجاح',
            'deactivated-failed' => 'تعذّر تحديث حالة مسؤول البائع',
            'created-failed' => 'تعذّر إنشاء مسؤول البائع',
            'updated-failed' => 'تعذّر تحديث مسؤول البائع',
            'deleted-failed' => 'تعذّر حذف مسؤول البائع',
            'not-found' => 'مسؤول البائع غير موجود.',
        ],

        'vendor_roles' => [
            'vendor_roles' => 'أدوار البائعين',
            'show' => 'عرض أدوار البائعين',
            'create' => 'إنشاء دور مورّد',
            'update' => 'تحديث دور مورّد',
            'destroy' => 'حذف دور مورّد',
            'created-successfully' => 'تم إنشاء دور البائع بنجاح',
            'updated-successfully' => 'تم تحديث دور البائع بنجاح',
            'deleted-successfully' => 'تم حذف دور البائع بنجاح',
            'created-failed' => 'تعذّر إنشاء دور البائع',
            'updated-failed' => 'تعذّر تحديث دور البائع',
            'deleted-failed' => 'تعذّر حذف دور البائع',
        ],
    ],

    'vendor' => [
        'my_vendor' => [
            'my_vendor' => 'ملف البائع الخاص بي',
            'show' => 'عرض ملف البائع الخاص بي',
            'update' => 'تحديث ملف البائع الخاص بي',
        ],

        'vendor_staff' => [
            'vendor_staff' => 'موظفو البائع',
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
            'restored-successfully' => 'تمت استعادة الموظف بنجاح',
            'not-found' => 'الموظف غير موجود.',

            'cannot-assign-privileged-role' => 'لا يمكنك تعيين دور بكامل الصلاحيات.',
            'cannot-assign-role-beyond-grant' => 'لا يمكنك تعيين دور يمنح صلاحيات لا تملكها.',
            'cannot-mutate-owner' => 'يمكن لمالك فقط تعديل حساب مالك آخر.',
            'cannot-mutate-more-privileged-staff' => 'لا يمكنك تعديل موظف يملك صلاحيات تفوق صلاحياتك.',
            'cannot-change-own-security-fields' => 'لا يمكنك تغيير دورك أو حالة الملكية أو حالة التفعيل الخاصة بك.',
            'cannot-change-owner-status' => 'يمكن لمالك فقط منح أو إلغاء حالة الملكية.',
            'cannot-change-own-status' => 'لا يمكنك تغيير حالة التفعيل الخاصة بك.',
            'cannot-remove-last-owner' => 'لا يمكن تخفيض رتبة أو تعطيل أو إزالة آخر مالك نشط.',
            'cannot-transfer-ownership' => 'يمكن للمالك الحالي فقط نقل ملكيته إلى عضو آخر في الفريق.',
            'invalid-ownership-recipient' => 'يجب أن يكون المالك الجديد نشطًا وأن يملك صلاحية إدارة الفريق.',
            'ownership-transferred' => 'تم نقل الملكية بنجاح.',
            'privilege-actor-required' => 'يلزم وجود فاعل مصادق عليه لتنفيذ هذا الإجراء.',

            'invite' => [
                'sent-successfully' => 'تم إرسال الدعوة بنجاح.',
                'resent-successfully' => 'تمت إعادة إرسال الدعوة بنجاح.',
                'revoked-successfully' => 'تم إلغاء الدعوة بنجاح.',
                'accepted-successfully' => 'تم قبول الدعوة. حسابك أصبح نشطًا الآن.',
                'already-staff' => 'هذا البريد الإلكتروني مسجّل بالفعل لدى أحد أعضاء فريق البائع.',
                'invalid-role' => 'الدور المحدد لا يتبع حساب البائع.',
                'grant-changed' => 'لم تعد هذه الدعوة صالحة. اطلب من مسؤول البائع إعادة إرسالها.',
                'already-accepted' => 'تم قبول هذه الدعوة بالفعل.',
                'revoked' => 'تم إلغاء هذه الدعوة.',
                'expired' => 'انتهت صلاحية هذه الدعوة. اطلب من مسؤول البائع إعادة إرسالها.',
                'invalid-token' => 'رابط الدعوة غير صالح.',
                'email-subject' => 'تمت دعوتك للانضمام إلى :vendor',
                'email-intro' => 'تمت دعوتك للانضمام إلى فريق :vendor. اضغط أدناه لتعيين كلمة المرور وتفعيل حسابك.',
                'email-action' => 'قبول الدعوة',
                'email-expiry' => 'ينتهي صلاحية رابط الدعوة خلال :hours ساعة.',
            ],
        ],

        'vendor_roles' => [
            'vendor_roles' => 'أدوار البائعين',
            'show' => 'عرض الأدوار',
            'create' => 'إنشاء دور',
            'update' => 'تحديث دور',
            'destroy' => 'حذف دور',
            'created-successfully' => 'تم إنشاء الدور بنجاح',
            'updated-successfully' => 'تم تحديث الدور بنجاح',
            'deleted-successfully' => 'تم حذف الدور بنجاح',
            'not-found' => 'الدور غير موجود.',
            'cannot-grant-all-permission-type' => 'لا يمكنك إنشاء دور بكامل الصلاحيات.',
            'cannot-grant-permissions-beyond-grant' => 'لا يمكنك منح صلاحيات لا تملكها.',
            'cannot-delete-assigned-role' => 'لا يمكن حذف دور مرتبط بموظفين.',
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
    ],

    'export' => [
        'no_vendor_admins_found' => 'لا يوجد مسؤولو بائعين يطابقون معايير البحث.',
        'job_dispatched' => 'تمت إضافة طلب تصدير فريق البائع إلى قائمة الانتظار.',
        'too_many_rows' => 'صفِّ النتائج لتصدير :limit عضوًا أو أقل.',
        'failed_to_start' => 'تعذّر بدء عملية التصدير.',
    ],

];
