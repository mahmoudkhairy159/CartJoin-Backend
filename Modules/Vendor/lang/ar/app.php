<?php

declare(strict_types=1);

return [

    'admin' => [
        'vendors' => [
            'vendors' => 'البائعين',
            'show' => 'عرض البائعين',
            'create' => 'إنشاء مورّد',
            'update' => 'تحديث مورّد',
            'destroy' => 'حذف مورّد',
            'export' => 'تصدير البائعين',
            'import' => 'استيراد البائعين',
            'created-successfully' => 'تم إنشاء البائع بنجاح',
            'updated-successfully' => 'تم تحديث البائع بنجاح',
            'deleted-successfully' => 'تم حذف البائع بنجاح',
            'is-active-updated-successfully' => 'تم تحديث حالة البائع بنجاح',
            'deactivated-failed' => 'تعذّر تحديث حالة البائع',
            'created-failed' => 'تعذّر إنشاء البائع',
            'updated-failed' => 'تعذّر تحديث البائع',
            'deleted-failed' => 'تعذّر حذف البائع',
            'delete-retained-records' => 'عطّل هذا البائع للحفاظ على سجلاته المرتبطة وسجل معاملاته.',
            'not-found' => 'البائع غير موجود.',
        ],

        'tenant_vendors' => [
            'tenant_vendors' => 'موردو المتجر',
            'show' => 'عرض موردو المتجر',
            'create' => 'إلحاق مورّد بمتجر',
            'approve' => 'الموافقة على مورّد',
            'vendor-inactive' => 'فعّل البائع قبل الموافقة على مشاركته في المتجر.',
            'owner-required' => 'أنشئ أو استعد مالكًا نشطًا للبائع لديه صلاحيات إدارة الموظفين قبل الموافقة على المشاركة.',
            'suspend' => 'تعليق مورّد',
            'pending' => 'إعادة البائع إلى قيد الانتظار',
            'reject' => 'رفض مورّد',
            'commission_update' => 'تحديث العمولة',
            'created-successfully' => 'تم ربط البائع بالمتجر.',
            'approved-successfully' => 'تمت الموافقة على البائع بنجاح',
            'suspended-successfully' => 'تم تعليق البائع بنجاح',
            'rejected-successfully' => 'تم رفض البائع بنجاح',
            'commission-updated-successfully' => 'تم تحديث عمولة البائع بنجاح',
            'pending-successfully' => 'تمت إعادة حالة البائع إلى قيد الانتظار بنجاح',
            'active-limit-reached' => 'بلغ هذا المتجر الحد الأقصى وهو :limit ارتباطاً مع بائعين معتمدين.',
            'invalid-transition' => 'هذا الانتقال في الحالة غير مسموح به.',
            'duplicate-association' => 'هذا البائع مرتبط بالمتجر بالفعل.',
            'not-found' => 'البائع غير مرتبط بهذا المتجر.',
        ],

        'vendor_documents' => [
            'vendor_documents' => 'مستندات البائع',
            'show' => 'عرض مستندات البائع',
            'create' => 'رفع مستند مورّد',
            'update' => 'تحديث مستند مورّد',
            'destroy' => 'حذف مستند مورّد',
            'approve' => 'الموافقة على مستند مورّد',
            'reject' => 'رفض مستند مورّد',
            'created-successfully' => 'تم إنشاء مستند البائع بنجاح',
            'updated-successfully' => 'تم تحديث مستند البائع بنجاح',
            'deleted-successfully' => 'تم حذف مستند البائع بنجاح',
            'approved-successfully' => 'تمت الموافقة على مستند البائع بنجاح',
            'rejected-successfully' => 'تم رفض مستند البائع بنجاح',
            'not-found' => 'مستند البائع غير موجود.',
        ],

        'vendor_payout_accounts' => [
            'vendor_payout_accounts' => 'حسابات تحويل مستحقات البائع',
            'show' => 'عرض حسابات تحويل مستحقات البائع',
            'create' => 'إنشاء حساب تحويل مستحقات مورّد',
            'update' => 'تحديث حساب تحويل مستحقات مورّد',
            'destroy' => 'حذف حساب تحويل مستحقات مورّد',
            'verify' => 'توثيق حساب تحويل مستحقات مورّد',
            'created-successfully' => 'تم إنشاء حساب تحويل مستحقات البائع بنجاح',
            'updated-successfully' => 'تم تحديث حساب تحويل مستحقات البائع بنجاح',
            'deleted-successfully' => 'تم حذف حساب تحويل مستحقات البائع بنجاح',
            'verified-successfully' => 'تم توثيق حساب تحويل مستحقات البائع بنجاح',
            'destination-changed' => 'تغيرت وجهة التحويل. أعد تحميل الحساب وراجع بيانات الوجهة الحالية.',
            'verification-already-recorded' => 'سبق تسجيل توثيق لهذه الوجهة. أعد تحميل الحساب للاطلاع على حالته الحالية.',
            'verification-evidence-required' => 'يتطلب توثيق وجهة التحويل مرجعًا للإثبات ومراجعًا مسجل الدخول.',
            'unapproved-relationship' => 'يجب أن تكون للبائع علاقة معتمدة مع هذا المتجر.',
            'unverified-successfully' => 'تمت إزالة توثيق حساب تحويل مستحقات البائع بنجاح',
            'duplicate-account' => 'يوجد حساب تحويل مستحقات بالفعل لهذا البائع والمتجر.',
            'not-found' => 'حساب تحويل مستحقات البائع غير موجود.',
        ],
    ],

    'tenant' => [
        'vendors' => [
            'vendors' => 'موردو السوق الإلكتروني',
            'show' => 'عرض البائعين',
            'approve' => 'الموافقة على مورّد',
            'suspend' => 'تعليق مورّد',
            'reject' => 'رفض مورّد',
            'commission_update' => 'تحديث العمولة',
            'approved-successfully' => 'تمت الموافقة على البائع بنجاح',
            'suspended-successfully' => 'تم تعليق البائع بنجاح',
            'rejected-successfully' => 'تم رفض البائع بنجاح',
            'commission-updated-successfully' => 'تم تحديث عمولة البائع بنجاح',
            'invalid-transition' => 'هذا الانتقال في الحالة غير مسموح به.',
            'not-found' => 'البائع غير موجود في سوقك الإلكتروني.',
        ],

        'vendor_payout_accounts' => [
            'vendor_payout_accounts' => 'حسابات تحويل مستحقات البائع',
            'show' => 'عرض حسابات تحويل مستحقات البائع',
            'not-found' => 'حساب تحويل مستحقات البائع غير موجود في سوقك الإلكتروني.',
        ],
    ],

    'vendor' => [
        'vendors' => [
            'updated-successfully' => 'تم تحديث ملف البائع بنجاح',
            'updated-failed' => 'تعذّر تحديث ملف البائع',
            'not-found' => 'البائع غير موجود.',
        ],

        'vendor_documents' => [
            'vendor_documents' => 'مستندات البائع',
            'show' => 'عرض مستندات البائع',
            'create' => 'رفع مستند بائع',
            'created-successfully' => 'تم رفع مستند البائع بنجاح',
            'not-found' => 'مستند البائع غير موجود.',
        ],

        'vendor_payout_accounts' => [
            'vendor_payout_accounts' => 'حسابات تحويل مستحقات البائع',
            'show' => 'عرض حسابات تحويل مستحقات البائع',
            'create' => 'إنشاء حساب تحويل مستحقات بائع',
            'update' => 'تحديث حساب تحويل مستحقات البائع',
            'destroy' => 'حذف حساب تحويل مستحقات البائع',
            'created-successfully' => 'تم إنشاء حساب تحويل مستحقات البائع بنجاح',
            'updated-successfully' => 'تم تحديث حساب تحويل مستحقات البائع بنجاح',
            'deleted-successfully' => 'تم حذف حساب تحويل مستحقات البائع بنجاح',
            'duplicate-account' => 'يوجد حساب تحويل مستحقات بالفعل لهذا البائع والمتجر.',
            'not-found' => 'حساب تحويل مستحقات البائع غير موجود.',
        ],
    ],

    'import' => [
        'file' => 'ملف الاستيراد',
        'chunk_size' => 'حجم الدفعة',
        'invalid_file_type' => 'يُسمح فقط بملفات Excel و CSV.',
        'file_too_large' => 'يجب ألا يتجاوز حجم الملف 10 ميجابايت.',
        'failed_to_upload' => 'تعذّر تخزين الملف المرفوع.',
        'job_dispatched' => 'تم إرسال مهمة الاستيراد بنجاح.',
        'preview_job_dispatched' => 'تم إدراج مهمة معاينة الاستيراد في قائمة الانتظار بنجاح. ستبدأ المعالجة قريبًا.',
        'failed_to_start' => 'تعذّر بدء عملية الاستيراد.',
        'preview_completed' => 'اكتملت معاينة الاستيراد. لم يتم حفظ أي بيانات.',
    ],

    'export' => [
        'no_vendors_found' => 'لم يتم العثور على أي موردين يطابقون المعايير المحددة.',
        'failed_to_start' => 'تعذّر بدء عملية التصدير.',
        'job_dispatched' => 'تم إدراج مهمة التصدير في قائمة الانتظار بنجاح. ستبدأ المعالجة قريبًا.',
        'job_status_retrieved' => 'تم جلب حالة مهمة التصدير.',
        'job_not_ready' => 'لم تنتهِ مهمة التصدير من المعالجة بعد.',
        'job_expired' => 'نتيجة مهمة التصدير لم تعد متاحة.',
    ],

];
