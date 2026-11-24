<?php

declare(strict_types=1);

return [
    'queue_operations' => ['title' => 'عمليات قائمة الانتظار', 'show' => 'عرض عمليات قائمة الانتظار'],
    'import-templates' => [
        'import-templates' => 'قوالب الاستيراد',
        'show' => 'عرض قوالب الاستيراد',
        'not-found' => 'قالب الاستيراد غير موجود.',
        'file-missing' => 'ملف قالب الاستيراد غير موجود على الخادم.',
    ],
    'configs' => [
        'configs' => 'الإعدادات',
        'show' => 'عرض الإعدادات',
        'update' => 'تحديث إعداد',
        'updated-successfully' => 'تم تحديث الإعداد بنجاح',
        'updated-failed' => 'فشل تحديث الإعداد',
        'unknown-key' => 'مفتاح الإعداد ":key" غير مسجل.',

        // أسماء عرض مفاتيح سجل الإعدادات (تبويب الإعدادات في البيانات المرجعية).
        // يُترجمها المستودع حسب لغة الطلب (Accept-Language)، ونص السجل
        // الإنجليزي هو الاحتياط لأي مفتاح ناقص هنا.
        'entries' => [
            'title_en' => 'العنوان (إنجليزي)',
            'title_ar' => 'العنوان (عربي)',
            'slogan_en' => 'الشعار (إنجليزي)',
            'slogan_ar' => 'الشعار (عربي)',
            'summary_en' => 'النبذة (إنجليزي)',
            'summary_ar' => 'النبذة (عربي)',
            'auth_user_phone_login_enabled' => 'تسجيل دخول العملاء برقم الهاتف',
            'auth_user_dual_login_enabled' => 'تسجيل دخول العملاء بالبريد الإلكتروني أو رقم الهاتف',
            'auth_user_sms_otp_enabled' => 'تفعيل رمز التحقق بالرسائل النصية للعملاء',
            'auth_user_otp_ttl_minutes' => 'مدة صلاحية رمز التحقق للعملاء (بالدقائق)',
            'auth_user_otp_max_attempts' => 'الحد الأقصى لمحاولات التحقق للعملاء',
            'auth_user_otp_resend_cooldown_seconds' => 'مدة الانتظار قبل إعادة إرسال رمز التحقق للعملاء (بالثواني)',
            'mobile_app_client_google_store_link' => 'رابط تطبيق العميل على Google Play',
            'mobile_app_client_apple_store_link' => 'رابط تطبيق العميل على App Store',
            'mobile_app_client_android_version' => 'إصدار أندرويد الحالي لتطبيق العميل',
            'mobile_app_client_ios_version' => 'إصدار iOS الحالي لتطبيق العميل',
            'mobile_app_client_android_minimum_version' => 'الحد الأدنى لإصدار أندرويد لتطبيق العميل',
            'mobile_app_client_ios_minimum_version' => 'الحد الأدنى لإصدار iOS لتطبيق العميل',
            'privacy_policy_en' => 'سياسة الخصوصية (إنجليزي)',
            'privacy_policy_ar' => 'سياسة الخصوصية (عربي)',
            'cancellation_policy_en' => 'سياسة الإلغاء (إنجليزي)',
            'cancellation_policy_ar' => 'سياسة الإلغاء (عربي)',
            'terms_of_services_en' => 'شروط الخدمة (إنجليزي)',
            'terms_of_services_ar' => 'شروط الخدمة (عربي)',
            'privacy_policy_client_en' => 'سياسة خصوصية العميل (إنجليزي)',
            'privacy_policy_client_ar' => 'سياسة خصوصية العميل (عربي)',
            'cancellation_policy_client_en' => 'سياسة إلغاء العميل (إنجليزي)',
            'cancellation_policy_client_ar' => 'سياسة إلغاء العميل (عربي)',
            'terms_of_services_client_en' => 'شروط خدمة العميل (إنجليزي)',
            'terms_of_services_client_ar' => 'شروط خدمة العميل (عربي)',
            'auto_delete_notifications' => 'الحذف التلقائي للإشعارات القديمة',
            'auto_delete_notifications_days' => 'حذف الإشعارات القديمة بعد عدد أيام',
        ],
    ],
    'tags' => [
        'tags' => 'الوسوم',
        'show' => 'عرض الوسوم',
        'create' => 'إنشاء وسم',
        'update' => 'تحديث وسم',
        'destroy' => 'حذف وسم',
        'created-successfully' => 'تم إنشاء الوسم بنجاح',
        'updated-successfully' => 'تم تحديث الوسم بنجاح',
        'deleted-successfully' => 'تم حذف الوسم بنجاح',
        'created-failed' => 'فشل إنشاء الوسم',
        'updated-failed' => 'فشل تحديث الوسم',
        'deleted-failed' => 'فشل حذف الوسم',
    ],

    'weekdays' => [
        'sunday' => 'الأحد',
        'monday' => 'الاثنين',
        'tuesday' => 'الثلاثاء',
        'wednesday' => 'الأربعاء',
        'thursday' => 'الخميس',
        'friday' => 'الجمعة',
        'saturday' => 'السبت',
    ],

    'colors' => [
        'colors' => 'الألوان',
        'show' => 'عرض الألوان',
        'create' => 'إنشاء لون جديد',
        'update' => 'تحديث لون',
        'destroy' => 'حذف لون نهائيًا',
        'created-successfully' => 'تم إنشاء اللون بنجاح',
        'updated-successfully' => 'تم تحديث اللون بنجاح',
        'deleted-successfully' => 'تم حذف اللون بنجاح',
        'created-failed' => 'فشل إنشاء اللون',
        'updated-failed' => 'فشل تحديث اللون',
        'deleted-failed' => 'فشل حذف اللون',
    ],

    'uploads' => [
        'uploads' => 'رفع الملفات',
        'generate' => 'إنشاء رابط رفع مسبق التوقيع',
    ],

    'vendor-acl' => [
        'colors' => [
            'label' => 'ألوان البائع',
            'show' => 'عرض الألوان',
        ],
        'tags' => [
            'label' => 'وسوم البائع',
            'show' => 'عرض الوسوم',
        ],
        'configs' => [
            'label' => 'إعدادات البائع',
            'show' => 'عرض إعدادات واجهة المتجر',
        ],
        'uploads' => [
            'label' => 'رفع ملفات البائع',
            'generate' => 'إنشاء رابط رفع مسبق التوقيع',
        ],
    ],

    'support-tickets' => [
        // moved to the Modules/SupportTicket module
    ],
];
