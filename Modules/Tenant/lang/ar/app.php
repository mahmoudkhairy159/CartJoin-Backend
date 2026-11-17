<?php

declare(strict_types=1);

return [
    'commerce' => ['downgrade-blocked' => 'يجب تسوية التزامات البائعين قبل التحويل إلى وضع المتجر', 'marketplace-required' => 'يتطلب هذا العرض وضع السوق وبائعًا نشطًا معتمدًا'],

    'admin' => [
        'tenants' => [
            'tenants' => 'المستأجرون',
            'show' => 'عرض المستأجرين',
            'create' => 'إنشاء مستأجر',
            'update' => 'تحديث مستأجر',
            'destroy' => 'إتلاف مستأجر',
            'export' => 'تصدير المستأجرين',
            'import' => 'استيراد المستأجرين',
            'created-successfully' => 'تم إنشاء المستأجر بنجاح',
            'updated-successfully' => 'تم تحديث المستأجر بنجاح',
            'deleted-successfully' => 'تم حذف المستأجر بنجاح',
            'is-active-updated-successfully' => 'تم تحديث حالة نشاط المستأجر بنجاح',
            'is-active-updated-failed' => 'فشل في تحديث حالة نشاط المستأجر',
        ],

        'tenant_branches' => [
            'created-successfully' => 'تم إنشاء فرع المستأجر بنجاح',
            'updated-successfully' => 'تم تحديث فرع المستأجر بنجاح',
            'deleted-successfully' => 'تم حذف فرع المستأجر بنجاح',
            'created-failed' => 'فشل في إنشاء فرع المستأجر',
            'updated-failed' => 'فشل في تحديث فرع المستأجر',
            'deleted-failed' => 'فشل في حذف فرع المستأجر',
            'tenant_branches' => 'فروع المستأجرين',
            'show' => 'عرض فروع المستأجرين',
            'create' => 'إنشاء فرع مستأجر',
            'update' => 'تحديث فرع مستأجر',
            'destroy' => 'إتلاف فرع مستأجر',
            'export' => 'تصدير فروع المستأجرين',
            'import' => 'استيراد فروع المستأجرين',
            'validation' => [
                'name-already-exists' => "اسم الفرع ':name' موجود بالفعل لهذا المستأجر.",
                'tenant-required' => 'يلزم تقديم مُعرّف مستأجر (tenant_id أو code) لتصفح الفروع.',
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
    ],

    'import' => [
        'file' => 'ملف الاستيراد',
        'chunk_size' => 'حجم الدفعة',
        'invalid_file_type' => 'يُسمح فقط بملفات Excel و CSV.',
        'file_too_large' => 'يجب ألا يتجاوز حجم الملف 10 ميجابايت.',
        'failed_to_upload' => 'فشل في تخزين الملف المرفوع.',
        'job_dispatched' => 'تم إرسال مهمة الاستيراد بنجاح.',
        'preview_job_dispatched' => 'تم جدولة مهمة معاينة الاستيراد بنجاح. ستبدأ المعالجة قريباً.',
        'failed_to_start' => 'فشل في بدء عملية الاستيراد.',
        'preview_completed' => 'اكتملت معاينة الاستيراد. لم يتم حفظ أي بيانات.',
    ],

    'export' => [
        'no_tenants_found' => 'لم يتم العثور على أي مستأجرين يطابقون المعايير المحددة.',
        'no_tenant_branches_found' => 'لم يتم العثور على أي فروع مستأجرين تطابق المعايير المحددة.',
        'failed_to_start' => 'فشل في بدء عملية التصدير.',
        'job_dispatched' => 'تم جدولة مهمة التصدير بنجاح. ستبدأ المعالجة قريباً.',
        'job_status_retrieved' => 'تم استرجاع حالة مهمة التصدير.',
        'job_not_ready' => 'لم تنتهِ مهمة التصدير من المعالجة بعد.',
        'job_expired' => 'لم تعد نتيجة مهمة التصدير متاحة.',
    ],

];
