<?php

declare(strict_types=1);

return [
    'users' => [
        'store-access-revoked' => 'أُلغي وصول العميل إلى هذا المتجر، مع الاحتفاظ بحسابه الموحد وسجل مشترياته.',
        'central-import-restricted' => 'استيراد هويات العملاء من اختصاص مدير المنصة. يدير مشغل المتجر علاقات متجره فقط.',
        'signup-origin-immutable' => 'لا يمكن تغيير متجر التسجيل بعد إنشاء حساب العميل.',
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
        'update-persistence-failed' => 'تعذر حفظ التحديث. يرجى المحاولة مرة أخرى.',
        'deleted-failed' => 'فشل حذف المستخدم',
        'restored-failed' => 'فشل استعادة المستخدم',
        'delete-account-successfully' => 'تم حذف الحساب بنجاح',
        'delete-account-failed' => 'فشل حذف الحساب',
        'data-updated-successfully' => 'تم تحديث بيانات المستخدم بنجاح',
        'is-active-updated-successfully' => 'تم تحديث حالة نشاط المستخدم بنجاح',
        'is-active-updated-failed' => 'فشل في تحديث حالة نشاط المستخدم',
        'addresses' => [
            'created-successfully' => 'تم إنشاء العنوان بنجاح',
            'updated-successfully' => 'تم تحديث العنوان بنجاح',
            'deleted-successfully' => 'تم حذف العنوان بنجاح',
            'default-shipping-set' => 'تم تعيين عنوان الشحن الافتراضي بنجاح',
            'default-billing-set' => 'تم تعيين عنوان الفوترة الافتراضي بنجاح',
            'validation' => [
                'invalid_country' => 'الدولة المختارة غير صالحة أو غير نشطة.',
                'invalid_state' => 'المنطقة المختارة غير صالحة أو غير نشطة.',
                'state_country_mismatch' => 'المنطقة المختارة لا تنتمي إلى الدولة المختارة.',
                'invalid_city' => 'المدينة المختارة غير صالحة أو غير نشطة.',
                'city_state_mismatch' => 'المدينة المختارة لا تنتمي إلى المنطقة المختارة.',
                'city_country_mismatch' => 'المدينة المختارة لا تنتمي إلى الدولة المختارة.',
            ],
        ],
    ],

    'export' => [
        'no_users_found' => 'لم يتم العثور على مستخدمين للتصدير.',
        'failed_to_start' => 'فشل في بدء عملية التصدير.',
        'job_dispatched' => 'تم جدولة مهمة التصدير بنجاح. ستبدأ المعالجة قريباً.',
        'job_status_retrieved' => 'تم استرجاع حالة مهمة التصدير.',
        'job_not_ready' => 'لم تنتهِ مهمة التصدير من المعالجة بعد.',
        'job_expired' => 'لم تعد نتيجة مهمة التصدير متاحة.',
    ],

    'import' => [
        'failed_to_upload' => 'فشل في تحميل ملف الاستيراد.',
        'failed_to_start' => 'فشل في بدء عملية الاستيراد.',
        'job_dispatched' => 'تم إرسال مهمة الاستيراد بنجاح. ستبدأ المعالجة قريباً.',
        'preview_job_dispatched' => 'تم جدولة مهمة معاينة الاستيراد بنجاح. ستبدأ المعالجة قريباً.',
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

];
