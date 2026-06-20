<?php

return [
    'users' => [
        'users' => 'المستخدمين',
        'user' => 'المستخدم',
        'show' => 'عرض المستخدمين',
        'create' => 'إنشاء مستخدم',
        'update' => 'تحديث مستخدم',
        'delete' => 'حذف مستخدم',
        'destroy' => 'حذف مستخدم',
        'created-successfully' => 'تم إنشاء المستخدم بنجاح',
        'updated-successfully' => 'تم تحديث المستخدم بنجاح',
        'deleted-successfully' => 'تم حذف المستخدم بنجاح',
        'restored-successfully' => 'تم استعادة المستخدم بنجاح',
        'created-failed' => 'فشل إنشاء المستخدم',
        'updated-failed' => 'فشل تحديث المستخدم',
        'deleted-failed' => 'فشل حذف المستخدم',
        'restored-failed' => 'فشل استعادة المستخدم',
        'delete-account-successfully' => 'تم حذف الحساب بنجاح',
        'delete-account-message' => 'تم تحديد حسابك للحذف، إذا كنت ترغب في استعادة حسابك، يرجى الاتصال بالدعم.',
        'delete-account-failed' => 'فشل حذف الحساب',
        'data-updated-successfully' => 'تم تحديث بيانات المستخدم بنجاح',

    ],

    'export' => [
        'no_users_found' => 'لم يتم العثور على مستخدمين للتصدير.',
        'failed_to_start' => 'فشل في بدء عملية التصدير.',
        'job_dispatched' => 'تم إرسال مهمة التصدير بنجاح. سيتم إشعارك عند اكتمالها.',
    ],

    'import' => [
        'file_required' => 'ملف الاستيراد مطلوب.',
        'file_invalid' => 'يرجى تحميل ملف صالح.',
        'file_type_invalid' => 'يُسمح فقط بملفات Excel (.xlsx, .xls) و CSV.',
        'file_too_large' => 'يجب ألا يتجاوز حجم الملف 10 ميجابايت.',
        'chunk_size_invalid' => 'يجب أن يكون حجم المجموعة رقماً صالحاً.',
        'chunk_size_min' => 'يجب أن يكون حجم المجموعة 10 على الأقل.',
        'chunk_size_max' => 'يجب ألا يتجاوز حجم المجموعة 1000.',
        'failed_to_upload' => 'فشل في تحميل ملف الاستيراد.',
        'failed_to_start' => 'فشل في بدء عملية الاستيراد.',
        'job_dispatched' => 'تم إرسال مهمة الاستيراد بنجاح. ستبدأ المعالجة قريباً.',
        'preview_completed' => 'اكتملت معاينة الاستيراد. لم يتم حفظ أي بيانات.',
        'invalid_file_type' => 'نوع ملف غير صالح. يتم دعم ملفات Excel و CSV فقط.',
        'file' => 'ملف الاستيراد',
        'chunk_size' => 'حجم المجموعة',
    ],

    'validation' => [
        'corporate_tenant_employee_only' => 'يمكن للمستأجرين المؤسسات فقط الحصول على مستخدمين من الموظفين.',
        'school_tenant_student_only' => 'يمكن للمستأجرين المدارس فقط الحصول على مستخدمين من الطلاب.',
    ],

    'auth' => [
        'inactive-account-message' => 'حسابك غير نشط حالياً. يرجى الاتصال بالدعم للمساعدة.',
        'blocked-account-message' => 'تم حظر حسابك لأسباب أمنية. اتصل بالدعم لحل المشكلة.',
        'deleted-account-message' => 'تم تحديد حسابك للحذف، إذا كنت ترغب في استعادة حسابك، يرجى الاتصال بالدعم.',

        'otp' => [
            'your_otp_code_is' => 'رمز التحقق الخاص بك هو : :otp',
            'otp_code_valid_for_x_minutes' => 'رمز التحقق صالح لمدة :minutes دقائق.',
            'otp_email_subject' => 'رمز التحقق',
            'invalid_otp' => 'رمز تحقق غير صالح',
            'valid_otp' => 'رمز تحقق صالح',
            'cant_resend_otp_code' => 'لا يمكن إعادة إرسال رمز التحقق',
            'otp_code_resend_successfully' => 'تم إعادة إرسال رمز التحقق بنجاح',
            'already_sent_otp_code' => 'تم إرسال رمز التحقق بالفعل إلى بريدك الإلكتروني',
            'otp_sent_successfully' => 'تم إرسال رمز التحقق الخاص بك بنجاح',
            'cant_send' => 'لا يمكن إرسال رمز التحقق',
            'otp_code_sms_message' => 'رمز التحقق الخاص بك هو : :otp ، هذا الرمز صالح لمدة :minutes دقائق.',
            'greeting_message' => 'مرحباً! إليك رمز التحقق الخاص بك.',
            'ignore_message' => 'إذا لم تطلب رمز التحقق هذا، يرجى تجاهل هذا البريد الإلكتروني.',
            'footer_message' => 'تم إرسال هذا البريد الإلكتروني من :website. يرجى عدم الرد على هذا البريد الإلكتروني.',
        ],
        'register' => [
            'success_register_message' => 'تم التسجيل بنجاح، وتم إرسال رمز التحقق عبر الرسائل القصيرة.',
        ],
        'login' => [
            'invalid_email_or_password' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة',
            'invalid_credentials' => 'بيانات الاعتماد غير صحيحة',
            'your_account_is_blocked' => 'تم حظر حسابك',
            'your_account_is_inactive' => 'حسابك غير نشط',
            'logged_in_successfully' => 'تم تسجيل الدخول بنجاح',
            'logged_in_successfully_and_Verification_code_sent' => 'تم تسجيل الدخول بنجاح وتم إرسال رمز التحقق عبر الرسائل القصيرة.',
        ],
        'verification' => [
            'invalid_otp' => 'رمز تحقق غير صالح',
            'verification_failed' => 'فشل التحقق',
            'already_verified' => 'تم التحقق بالفعل',
            'verified_successfully' => 'تم التحقق بنجاح',
            'cant_resend_verification_otp_code' => 'لا يمكن إعادة إرسال رمز التحقق',
            'verification_otp_code_resend_successfully' => 'تم إعادة إرسال رمز التحقق بنجاح',
        ],
        'logout' => [
            'logout_successfully' => 'تم تسجيل الخروج بنجاح',
            'logout_failed' => 'غير قادر على تسجيل الخروج. يرجى المحاولة مرة أخرى.',
        ],
        'token' => [
            'refresh_success' => 'تم تحديث الرمز المميز بنجاح.',
            'refresh_failed' => 'غير قادر على تحديث الرمز المميز. يرجى المحاولة مرة أخرى.',
        ],
        'validation' => [
            'validation_error' => 'البيانات المقدمة غير صحيحة.',
            'invalid_credentials' => 'بيانات الاعتماد المقدمة غير صحيحة.',
        ],
        'password' => [
            'invalid_old_password' => 'كلمة المرور القديمة غير صحيحة',
            'updated_successfully' => 'تم تحديث كلمة المرور بنجاح',
        ],
        'reset-password' => [
            'reset-successfully' => 'تم إعادة تعيين كلمة المرور بنجاح',
            'reset-failed' => 'فشل إعادة تعيين كلمة المرور',
            'user-not-found' => 'لم يتم العثور على المستخدم أو أن حسابه غير نشط.',
        ],
        'social' => [
            'invalid_token' => 'رمز تسجيل الدخول الاجتماعي غير صالح.',
        ],
        'reset_password_otp' => [
            'subject' => 'إعادة تعيين كلمة المرور - رمز التحقق',
            'greeting_message' => 'مرحباً! لقد طلبت إعادة تعيين كلمة المرور.',
            'your_otp_code_is' => 'رمز التحقق الخاص بك هو: :otp',
            'otp_code_valid_for_x_minutes' => 'رمز التحقق هذا صالح لمدة :minutes دقائق.',
            'ignore_message' => 'إذا لم تطلب إعادة تعيين كلمة المرور، يرجى تجاهل هذا البريد الإلكتروني.',
            'footer_message' => 'تم إرسال هذا البريد الإلكتروني من :website. يرجى عدم الرد على هذا البريد الإلكتروني.',
        ],
    ],
    'rides' => [
        'no-current-ride' => 'لا توجد رحلة حالية.',
        'current-ride-found' => 'تم العثور على رحلة حالية.',
    ],
];
