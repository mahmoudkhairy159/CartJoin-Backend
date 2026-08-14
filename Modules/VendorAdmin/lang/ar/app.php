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

            'cannot-assign-privileged-role' => 'لا يمكنك تعيين دور بكامل الصلاحيات.',
            'cannot-assign-role-beyond-grant' => 'لا يمكنك تعيين دور يمنح صلاحيات لا تملكها.',
            'cannot-mutate-owner' => 'يمكن لمالك فقط تعديل حساب مالك آخر.',
            'cannot-mutate-more-privileged-staff' => 'لا يمكنك تعديل موظف يملك صلاحيات تفوق صلاحياتك.',
            'cannot-change-own-security-fields' => 'لا يمكنك تغيير دورك أو حالة الملكية أو حالة التفعيل الخاصة بك.',
            'cannot-change-owner-status' => 'يمكن لمالك فقط منح أو إلغاء حالة الملكية.',
            'cannot-change-own-status' => 'لا يمكنك تغيير حالة التفعيل الخاصة بك.',
            'cannot-remove-last-owner' => 'لا يمكن تخفيض رتبة أو تعطيل أو إزالة آخر مالك نشط.',
            'privilege-actor-required' => 'يلزم وجود فاعل مصادق عليه لتنفيذ هذا الإجراء.',

            'invite' => [
                'sent-successfully' => 'تم إرسال الدعوة بنجاح.',
                'resent-successfully' => 'تم إعادة إرسال الدعوة بنجاح.',
                'revoked-successfully' => 'تم إلغاء الدعوة بنجاح.',
                'accepted-successfully' => 'تم قبول الدعوة. حسابك أصبح نشطًا الآن.',
                'already-staff' => 'هذا البريد الإلكتروني ينتمي بالفعل إلى أحد موظفي المورّد الخاص بك.',
                'invalid-role' => 'الدور المحدد لا ينتمي إلى المورّد الخاص بك.',
                'already-accepted' => 'تم قبول هذه الدعوة بالفعل.',
                'revoked' => 'تم إلغاء هذه الدعوة.',
                'expired' => 'انتهت صلاحية هذه الدعوة. اطلب من مسؤول المورّد إعادة إرسالها.',
                'invalid-token' => 'رابط الدعوة غير صالح.',
                'email-subject' => 'تمت دعوتك للانضمام إلى :vendor',
                'email-intro' => 'تمت دعوتك للانضمام إلى فريق :vendor. اضغط أدناه لتعيين كلمة المرور وتفعيل حسابك.',
                'email-action' => 'قبول الدعوة',
                'email-expiry' => 'ينتهي صلاحية رابط الدعوة خلال :hours ساعة.',
            ],
        ],

        'vendor_roles' => [
            'vendor_roles' => 'أدوار الموردين',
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
