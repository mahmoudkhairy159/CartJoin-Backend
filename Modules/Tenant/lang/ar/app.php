<?php

declare(strict_types=1);

return [
    'domains' => [
        'unavailable' => 'لا يمكن ربط هذا النطاق بالمتجر.',
        'txt_not_found' => 'انشر سجل DNS من نوع TXT المعروض وانتظر ظهوره قبل التحقق من النطاق.',
    ],
    'lifecycle' => [
        'stale_version' => 'تغيّرت حالة المتجر. حدّث الصفحة وحاول مرة أخرى.',
        'invalid_transition' => 'هذا الإجراء غير متاح في الحالة الحالية للمتجر.',
        'deletion_blocked' => 'المتجر نشط أو لديه سجلات يجب الاحتفاظ بها. يمكنك أرشفته لإغلاق واجهة المتجر والاحتفاظ بالسجلات.',
        'lifecycle_command_required' => 'استخدم إجراء دورة حياة المتجر لتحديث حالته وتسجيل السبب.',
        'provisioning_key_reused' => 'مفتاح الطلب هذا مرتبط ببيانات إنشاء متجر مختلف.',
    ],
    'commerce' => ['downgrade-blocked' => 'سوِّ التزامات البائعين أولًا، ثم حوّل إلى وضع المتجر.', 'marketplace-required' => 'يتطلب هذا العرض وضع السوق الإلكتروني وبائعًا نشطًا معتمدًا'],

    'admin' => [
        'tenants' => [
            'tenants' => 'المتاجر',
            'show' => 'عرض المتاجر',
            'create' => 'إنشاء متجر',
            'update' => 'تحديث متجر',
            'destroy' => 'حذف متجر',
            'export' => 'تصدير المتاجر',
            'import' => 'استيراد المتاجر',
            'created-successfully' => 'تم إنشاء المتجر بنجاح',
            'updated-successfully' => 'تم تحديث المتجر بنجاح',
            'deleted-successfully' => 'تم حذف المتجر بنجاح',
            'finance-history-retained' => 'لهذا المتجر سجلات مالية. علّق المتجر للاحتفاظ بسجلات التسويات والمدفوعات.',
            'is-active-updated-successfully' => 'تم تحديث حالة نشاط المتجر بنجاح',
            'is-active-updated-failed' => 'تعذّر تحديث حالة نشاط المتجر',
        ],

        'tenant_branches' => [
            'created-successfully' => 'تم إنشاء فرع المتجر بنجاح',
            'updated-successfully' => 'تم تحديث فرع المتجر بنجاح',
            'deleted-successfully' => 'تم حذف فرع المتجر بنجاح',
            'created-failed' => 'تعذّر إنشاء فرع المتجر',
            'updated-failed' => 'تعذّر تحديث فرع المتجر',
            'deleted-failed' => 'تعذّر حذف فرع المتجر',
            'tenant_branches' => 'فروع المتاجر',
            'show' => 'عرض فروع المتاجر',
            'create' => 'إنشاء فرع متجر',
            'update' => 'تحديث فرع متجر',
            'destroy' => 'حذف فرع متجر',
            'export' => 'تصدير فروع المتاجر',
            'import' => 'استيراد فروع المتاجر',
            'validation' => [
                'name-already-exists' => "اسم الفرع ':name' موجود بالفعل لهذا المتجر.",
                'tenant-required' => 'أدخل معرّف المتجر (tenant_id) أو الكود (code) لعرض فروعه.',
            ],
        ],
    ],

    'tenant' => [
        'my-tenant-management' => [
            'my-tenant-management' => 'إدارة بيانات المتجر',
            'show' => 'عرض المعلومات',
            'store' => 'إنشاء فرع',
            'update' => 'تحديث المعلومات',
            'update-working-hours' => 'تحديث ساعات العمل',
            'update-owners' => 'تحديث بيانات أصحاب المتجر',
            'destroy' => 'حذف فرع',
        ],

        'notifications' => [
            'settings-retrieved' => 'تم جلب إعدادات الإشعارات بنجاح',
            'settings-updated' => 'تم تحديث إعدادات الإشعارات بنجاح',
        ],

        'tenants' => [
            'updated-successfully' => 'تم تحديث المتجر بنجاح',
            'updated-failed' => 'تعذّر تحديث المتجر',
            'suspension-reason' => 'أوقفت إدارة المنصة هذا المتجر.',
            'suspension-remediation' => 'تواصل مع دعم المنصة لمراجعة الإيقاف وطلب إعادة التفعيل.',
        ],

        'tenant_branches' => [
            'created-successfully' => 'تم إنشاء فرع المتجر بنجاح',
            'updated-successfully' => 'تم تحديث فرع المتجر بنجاح',
            'deleted-successfully' => 'تم حذف فرع المتجر بنجاح',
            'created-failed' => 'تعذّر إنشاء فرع المتجر',
            'updated-failed' => 'تعذّر تحديث فرع المتجر',
            'deleted-failed' => 'تعذّر حذف فرع المتجر',
        ],
    ],

    'import' => [
        'file' => 'ملف الاستيراد',
        'chunk_size' => 'حجم الدفعة',
        'invalid_file_type' => 'يُسمح فقط بملفات Excel و CSV.',
        'file_too_large' => 'يجب ألا يتجاوز حجم الملف 10 ميجابايت.',
        'failed_to_upload' => 'تعذّر تخزين الملف المرفوع.',
        'job_dispatched' => 'تم إرسال مهمة الاستيراد بنجاح.',
        'preview_job_dispatched' => 'تم جدولة مهمة معاينة الاستيراد بنجاح. ستبدأ المعالجة قريباً.',
        'failed_to_start' => 'تعذّر بدء عملية الاستيراد.',
        'preview_completed' => 'اكتملت معاينة الاستيراد. لم يتم حفظ أي بيانات.',
    ],

    'export' => [
        'no_tenants_found' => 'لا توجد متاجر تطابق معايير البحث.',
        'no_tenant_branches_found' => 'لا توجد فروع متاجر تطابق معايير البحث.',
        'failed_to_start' => 'تعذّر بدء عملية التصدير.',
        'job_dispatched' => 'تم جدولة مهمة التصدير بنجاح. ستبدأ المعالجة قريباً.',
        'job_status_retrieved' => 'تم جلب حالة مهمة التصدير.',
        'job_not_ready' => 'لم تنتهِ مهمة التصدير من المعالجة بعد.',
        'job_expired' => 'لم تعد نتيجة مهمة التصدير متاحة.',
    ],

];
