<?php

declare(strict_types=1);

return [
    'users' => [
        'users' => 'المستخدمين',
        'show' => 'عرض المستخدمين',
        'create' => 'إنشاء مستخدم',
        'update' => 'تحديث مستخدم',
        'destroy' => 'حذف مستخدم',
        'export' => 'تصدير المستخدمين',
        'import' => 'استيراد المستخدمين',
        'created-successfully' => 'تم إنشاء المستخدم بنجاح',
        'updated-successfully' => 'تم تحديث المستخدم بنجاح',
        'deleted-successfully' => 'تم حذف المستخدم بنجاح',
        'restored-successfully' => 'تم استعادة المستخدم بنجاح',
        'created-failed' => 'فشل إنشاء المستخدم',
        'updated-failed' => 'فشل تحديث المستخدم',
        'deleted-failed' => 'فشل حذف المستخدم',
        'restored-failed' => 'فشل استعادة المستخدم',
        'delete-account-successfully' => 'تم حذف الحساب بنجاح',
        'delete-account-failed' => 'فشل حذف الحساب',
        'data-updated-successfully' => 'تم تحديث بيانات المستخدم بنجاح',
        'is-active-updated-successfully' => 'تم تحديث حالة نشاط المستخدم بنجاح',
        'is-active-updated-failed' => 'فشل في تحديث حالة نشاط المستخدم',
    ],

    'export' => [
        'no_users_found' => 'لم يتم العثور على مستخدمين للتصدير.',
        'failed_to_start' => 'فشل في بدء عملية التصدير.',
    ],

    'import' => [
        'failed_to_upload' => 'فشل في تحميل ملف الاستيراد.',
        'failed_to_start' => 'فشل في بدء عملية الاستيراد.',
        'job_dispatched' => 'تم إرسال مهمة الاستيراد بنجاح. ستبدأ المعالجة قريباً.',
        'preview_completed' => 'اكتملت معاينة الاستيراد. لم يتم حفظ أي بيانات.',
        'file' => 'ملف الاستيراد',
        'chunk_size' => 'حجم المجموعة',
        'invalid_file_type' => 'نوع ملف غير صالح. يتم دعم ملفات Excel و CSV فقط.',
        'file_too_large' => 'يجب ألا يتجاوز حجم الملف 10 ميجابايت.',
    ],

    'validation' => [
        'corporate_tenant_employee_only' => 'يمكن للمستأجرين المؤسسات فقط الحصول على مستخدمين من الموظفين.',
        'school_tenant_student_only' => 'يمكن للمستأجرين المدارس فقط الحصول على مستخدمين من الطلاب.',
    ],

    'auth' => [
        /*
        |----------------------------------------------------------------------
        | OTP notification template keys — used by SendOtpNotification etc.
        | Response/exception messages have moved to auth::app.user.*
        |----------------------------------------------------------------------
        */
        'otp' => [
            'your_otp_code_is'              => 'رمز التحقق الخاص بك هو : :otp',
            'otp_code_valid_for_x_minutes'   => 'رمز التحقق صالح لمدة :minutes دقائق.',
            'otp_email_subject'              => 'رمز التحقق',
            'otp_code_sms_message'           => 'رمز التحقق الخاص بك هو : :otp ، هذا الرمز صالح لمدة :minutes دقائق.',
            'greeting_message'               => 'مرحباً! إليك رمز التحقق الخاص بك.',
            'ignore_message'                 => 'إذا لم تطلب رمز التحقق هذا، يرجى تجاهل هذا البريد الإلكتروني.',
            'footer_message'                 => 'تم إرسال هذا البريد الإلكتروني من :website. يرجى عدم الرد على هذا البريد الإلكتروني.',
        ],
        'verification' => [
            'verification_failed'                       => 'فشل التحقق',
            'already_verified'                          => 'تم التحقق بالفعل',
            'verified_successfully'                     => 'تم التحقق بنجاح',
            'cant_resend_verification_otp_code'         => 'لا يمكن إعادة إرسال رمز التحقق',
            'verification_otp_code_resend_successfully' => 'تم إعادة إرسال رمز التحقق بنجاح',
        ],
        'reset_password_otp' => [
            'subject'                       => 'إعادة تعيين كلمة المرور - رمز التحقق',
            'greeting_message'              => 'مرحباً! لقد طلبت إعادة تعيين كلمة المرور.',
            'your_otp_code_is'              => 'رمز التحقق الخاص بك هو: :otp',
            'otp_code_valid_for_x_minutes'  => 'رمز التحقق هذا صالح لمدة :minutes دقائق.',
            'ignore_message'                => 'إذا لم تطلب إعادة تعيين كلمة المرور، يرجى تجاهل هذا البريد الإلكتروني.',
            'footer_message'                => 'تم إرسال هذا البريد الإلكتروني من :website. يرجى عدم الرد على هذا البريد الإلكتروني.',
        ],
    ],
];
