<?php

declare(strict_types=1);

return [

    'admin' => [
        'vendors' => [
            'vendors' => 'الموردين',
            'show' => 'عرض الموردين',
            'create' => 'إنشاء مورّد',
            'update' => 'تحديث مورّد',
            'destroy' => 'حذف مورّد',
            'export' => 'تصدير الموردين',
            'import' => 'استيراد الموردين',
            'created-successfully' => 'تم إنشاء المورّد بنجاح',
            'updated-successfully' => 'تم تحديث المورّد بنجاح',
            'deleted-successfully' => 'تم حذف المورّد بنجاح',
            'is-active-updated-successfully' => 'تم تحديث حالة المورّد بنجاح',
            'deactivated-failed' => 'فشل في تحديث حالة المورّد',
            'created-failed' => 'فشل في إنشاء المورّد',
            'updated-failed' => 'فشل في تحديث المورّد',
            'deleted-failed' => 'فشل في حذف المورّد',
            'not-found' => 'المورّد غير موجود.',
        ],

        'tenant_vendors' => [
            'tenant_vendors' => 'موردو المستأجر',
            'show' => 'عرض موردو المستأجر',
            'approve' => 'الموافقة على مورّد',
            'suspend' => 'تعليق مورّد',
            'reject' => 'رفض مورّد',
            'commission_update' => 'تحديث العمولة',
            'approved-successfully' => 'تمت الموافقة على المورّد بنجاح',
            'suspended-successfully' => 'تم تعليق المورّد بنجاح',
            'rejected-successfully' => 'تم رفض المورّد بنجاح',
            'commission-updated-successfully' => 'تم تحديث عمولة المورّد بنجاح',
            'pending-successfully' => 'تمت إعادة حالة المورّد إلى قيد الانتظار بنجاح',
            'not-found' => 'ارتباط المورّد بالمستأجر غير موجود.',
        ],
    ],

    'tenant' => [
        'vendors' => [
            'vendors' => 'موردو السوق',
            'show' => 'عرض الموردين',
            'approve' => 'الموافقة على مورّد',
            'suspend' => 'تعليق مورّد',
            'reject' => 'رفض مورّد',
            'commission_update' => 'تحديث العمولة',
            'approved-successfully' => 'تمت الموافقة على المورّد بنجاح',
            'suspended-successfully' => 'تم تعليق المورّد بنجاح',
            'rejected-successfully' => 'تم رفض المورّد بنجاح',
            'commission-updated-successfully' => 'تم تحديث عمولة المورّد بنجاح',
            'not-found' => 'المورّد غير موجود في السوق الخاص بك.',
        ],
    ],

    'vendor' => [
        'vendors' => [
            'updated-successfully' => 'تم تحديث ملف المورّد بنجاح',
            'updated-failed' => 'فشل في تحديث ملف المورّد',
            'not-found' => 'المورّد غير موجود.',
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
        'no_vendors_found' => 'لم يتم العثور على أي موردين يطابقون المعايير المحددة.',
        'failed_to_start' => 'فشل في بدء عملية التصدير.',
    ],

];
