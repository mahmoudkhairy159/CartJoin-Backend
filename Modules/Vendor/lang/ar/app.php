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
            'create' => 'إلحاق مورّد بمستأجر',
            'approve' => 'الموافقة على مورّد',
            'suspend' => 'تعليق مورّد',
            'pending' => 'إعادة المورّد إلى قيد الانتظار',
            'reject' => 'رفض مورّد',
            'commission_update' => 'تحديث العمولة',
            'created-successfully' => 'تم إلحاق المورّد بالمستأجر بنجاح',
            'approved-successfully' => 'تمت الموافقة على المورّد بنجاح',
            'suspended-successfully' => 'تم تعليق المورّد بنجاح',
            'rejected-successfully' => 'تم رفض المورّد بنجاح',
            'commission-updated-successfully' => 'تم تحديث عمولة المورّد بنجاح',
            'pending-successfully' => 'تمت إعادة حالة المورّد إلى قيد الانتظار بنجاح',
            'active-limit-reached' => 'بلغ هذا المتجر الحد الأقصى وهو :limit ارتباطاً مع بائعين معتمدين.',
            'invalid-transition' => 'هذا الانتقال في الحالة غير مسموح به.',
            'duplicate-association' => 'هذا المورّد مرتبط بالمستأجر بالفعل.',
            'not-found' => 'ارتباط المورّد بالمستأجر غير موجود.',
        ],

        'vendor_documents' => [
            'vendor_documents' => 'مستندات المورّد',
            'show' => 'عرض مستندات المورّد',
            'create' => 'رفع مستند مورّد',
            'update' => 'تحديث مستند مورّد',
            'destroy' => 'حذف مستند مورّد',
            'approve' => 'الموافقة على مستند مورّد',
            'reject' => 'رفض مستند مورّد',
            'created-successfully' => 'تم إنشاء مستند المورّد بنجاح',
            'updated-successfully' => 'تم تحديث مستند المورّد بنجاح',
            'deleted-successfully' => 'تم حذف مستند المورّد بنجاح',
            'approved-successfully' => 'تمت الموافقة على مستند المورّد بنجاح',
            'rejected-successfully' => 'تم رفض مستند المورّد بنجاح',
            'not-found' => 'مستند المورّد غير موجود.',
        ],

        'vendor_payout_accounts' => [
            'vendor_payout_accounts' => 'حسابات دفع المورّد',
            'show' => 'عرض حسابات دفع المورّد',
            'create' => 'إنشاء حساب دفع مورّد',
            'update' => 'تحديث حساب دفع مورّد',
            'destroy' => 'حذف حساب دفع مورّد',
            'verify' => 'توثيق حساب دفع مورّد',
            'created-successfully' => 'تم إنشاء حساب دفع المورّد بنجاح',
            'updated-successfully' => 'تم تحديث حساب دفع المورّد بنجاح',
            'deleted-successfully' => 'تم حذف حساب دفع المورّد بنجاح',
            'verified-successfully' => 'تم توثيق حساب دفع المورّد بنجاح',
            'unverified-successfully' => 'تمت إزالة توثيق حساب دفع المورّد بنجاح',
            'duplicate-account' => 'يوجد حساب دفع بالفعل لهذا المورّد والمستأجر.',
            'not-found' => 'حساب دفع المورّد غير موجود.',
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
            'invalid-transition' => 'هذا الانتقال في الحالة غير مسموح به.',
            'not-found' => 'المورّد غير موجود في السوق الخاص بك.',
        ],

        'vendor_payout_accounts' => [
            'vendor_payout_accounts' => 'حسابات دفع المورّد',
            'show' => 'عرض حسابات دفع المورّد',
            'not-found' => 'حساب دفع المورّد غير موجود في سوقك.',
        ],
    ],

    'vendor' => [
        'vendors' => [
            'updated-successfully' => 'تم تحديث ملف المورّد بنجاح',
            'updated-failed' => 'فشل في تحديث ملف المورّد',
            'not-found' => 'المورّد غير موجود.',
        ],



        'vendor_documents' => [
            'vendor_documents' => 'مستندات البائع',
            'show' => 'عرض مستندات البائع',
            'create' => 'رفع مستند بائع',
            'created-successfully' => 'تم رفع مستند المورّد بنجاح',
            'not-found' => 'مستند المورّد غير موجود.',
        ],

        'vendor_payout_accounts' => [
            'vendor_payout_accounts' => 'حسابات دفع البائع',
            'show' => 'عرض حسابات دفع البائع',
            'create' => 'إنشاء حساب دفع بائع',
            'update' => 'تحديث حساب دفع البائع',
            'destroy' => 'حذف حساب دفع البائع',
            'created-successfully' => 'تم إنشاء حساب دفع المورّد بنجاح',
            'updated-successfully' => 'تم تحديث حساب دفع المورّد بنجاح',
            'deleted-successfully' => 'تم حذف حساب دفع المورّد بنجاح',
            'duplicate-account' => 'يوجد حساب دفع بالفعل لهذا المورّد والمستأجر.',
            'not-found' => 'حساب دفع المورّد غير موجود.',
        ],
    ],

    'import' => [
        'file' => 'ملف الاستيراد',
        'chunk_size' => 'حجم الدفعة',
        'invalid_file_type' => 'يُسمح فقط بملفات Excel و CSV.',
        'file_too_large' => 'يجب ألا يتجاوز حجم الملف 10 ميجابايت.',
        'failed_to_upload' => 'فشل في تخزين الملف المرفوع.',
        'job_dispatched' => 'تم إرسال مهمة الاستيراد بنجاح.',
        'preview_job_dispatched' => 'تم إدراج مهمة معاينة الاستيراد في قائمة الانتظار بنجاح. ستبدأ المعالجة قريبًا.',
        'failed_to_start' => 'فشل في بدء عملية الاستيراد.',
        'preview_completed' => 'اكتملت معاينة الاستيراد. لم يتم حفظ أي بيانات.',
    ],

    'export' => [
        'no_vendors_found' => 'لم يتم العثور على أي موردين يطابقون المعايير المحددة.',
        'failed_to_start' => 'فشل في بدء عملية التصدير.',
        'job_dispatched' => 'تم إدراج مهمة التصدير في قائمة الانتظار بنجاح. ستبدأ المعالجة قريبًا.',
        'job_status_retrieved' => 'تم استرجاع حالة مهمة التصدير.',
        'job_not_ready' => 'لم تنتهِ مهمة التصدير من المعالجة بعد.',
        'job_expired' => 'نتيجة مهمة التصدير لم تعد متاحة.',
    ],

];
