<?php

declare(strict_types=1);

return [
    'users' => [
        'store-access-revoked' => 'أُلغي وصول العميل إلى هذا المتجر، مع الاحتفاظ بحسابه الموحد وسجل مشترياته.',
        'central-import-restricted' => 'استيراد بيانات تعريف العملاء من اختصاص مسؤول المنصة. يمكن لمسؤول المتجر إدارة ارتباط العملاء بمتجره فقط.',
        'signup-origin-immutable' => 'لا يمكن تغيير المتجر الذي سجّل العميل حسابه من خلاله.',
        'users' => 'العملاء',
        'show' => 'عرض العملاء',
        'create' => 'إنشاء عميل',
        'update' => 'تحديث عميل',
        'destroy' => 'حذف عميل',
        'export' => 'تصدير العملاء',
        'import' => 'استيراد العملاء',
        'created-successfully' => 'تم إنشاء العميل بنجاح',
        'updated-successfully' => 'تم تحديث العميل بنجاح',
        'deleted-successfully' => 'تم حذف العميل بنجاح',
        'restored-successfully' => 'تمت استعادة العميل بنجاح',
        'created-failed' => 'فشل إنشاء العميل',
        'updated-failed' => 'فشل تحديث العميل',
        'update-persistence-failed' => 'تعذر حفظ التحديث. يرجى المحاولة مرة أخرى.',
        'deleted-failed' => 'فشل حذف العميل',
        'restored-failed' => 'فشل استعادة العميل',
        'delete-account-successfully' => 'تم حذف الحساب بنجاح',
        'delete-account-failed' => 'فشل حذف الحساب',
        'data-updated-successfully' => 'تم تحديث بيانات العميل بنجاح',
        'is-active-updated-successfully' => 'تم تحديث حالة نشاط العميل بنجاح',
        'is-active-updated-failed' => 'تعذّر تحديث حالة نشاط العميل',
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
        'no_users_found' => 'لم يتم العثور على عملاء للتصدير.',
        'failed_to_start' => 'تعذّر بدء عملية التصدير.',
        'job_dispatched' => 'تمت جدولة مهمة التصدير بنجاح. ستبدأ المعالجة قريبًا.',
        'job_status_retrieved' => 'تم جلب حالة مهمة التصدير.',
        'job_not_ready' => 'لم تنتهِ مهمة التصدير من المعالجة بعد.',
        'job_expired' => 'لم تعد نتيجة مهمة التصدير متاحة.',
    ],

    'import' => [
        'failed_to_upload' => 'تعذّر تحميل ملف الاستيراد.',
        'failed_to_start' => 'تعذّر بدء عملية الاستيراد.',
        'job_dispatched' => 'تم إرسال مهمة الاستيراد بنجاح. ستبدأ المعالجة قريبًا.',
        'preview_job_dispatched' => 'تمت جدولة مهمة معاينة الاستيراد بنجاح. ستبدأ المعالجة قريبًا.',
        'preview_completed' => 'اكتملت معاينة الاستيراد. لم يتم حفظ أي بيانات.',
        'file' => 'ملف الاستيراد',
        'chunk_size' => 'حجم المجموعة',
        'invalid_file_type' => 'نوع ملف غير صالح. يتم دعم ملفات Excel و CSV فقط.',
        'file_too_large' => 'يجب ألا يتجاوز حجم الملف 10 ميجابايت.',
    ],

    'validation' => [
        'corporate_tenant_employee_only' => 'يمكن إضافة حسابات الموظفين فقط إلى متاجر المؤسسات.',
        'school_tenant_student_only' => 'يمكن إضافة حسابات الطلاب فقط إلى متاجر المدارس.',
    ],

];
