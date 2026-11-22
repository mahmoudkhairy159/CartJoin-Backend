<?php

declare(strict_types=1);

return [
    'invitation' => [
        'title' => 'قيّم مشترياتك',
        'message' => 'يمكنك مشاركة رأيك في المنتجات التي استلمتها من هذا المتجر.',
    ],
    'report-reasons' => [
        'Spam' => 'رسائل مزعجة أو تقييم مزيف',
        'Abuse' => 'محتوى مسيء',
        'PersonalInformation' => 'معلومات شخصية',
        'Other' => 'أخرى',
    ],

    'reviews' => [
        'restored' => 'أُعيد التقييم إلى قائمة المراجعة.',
        'list-retrieved' => 'تم جلب التقييمات.',
        'retrieved' => 'تم جلب التقييم.',
        'submitted' => 'تم إرسال التقييم.',
        'updated' => 'تم تحديث التقييم.',
        'deleted' => 'تم حذف التقييم.',
        'voted' => 'تم تسجيل التصويت.',
        'image-uploaded' => 'تم رفع الصورة.',
        'approved' => 'تمت الموافقة على التقييم.',
        'rejected' => 'تم رفض التقييم.',
        'responded' => 'تم نشر الرد.',
        'taken-down' => 'تمت إزالة التقييم.',
        'summary-retrieved' => 'تم جلب ملخص التقييم.',
        'settings-retrieved' => 'تم جلب إعدادات التقييم.',
    ],

    'questions' => [
        'list-retrieved' => 'تم جلب الأسئلة.',
        'retrieved' => 'تم جلب السؤال.',
        'asked' => 'تم طرح السؤال.',
        'published' => 'تم نشر السؤال.',
        'answered' => 'تمت الإجابة عن السؤال.',
    ],

    'review-status' => [
        'pending' => 'قيد الانتظار',
        'approved' => 'موافق عليه',
        'rejected' => 'مرفوض',
        'hidden' => 'مخفي',
    ],

    'question-status' => [
        'pending' => 'قيد الانتظار',
        'published' => 'منشور',
        'hidden' => 'مخفي',
    ],

    'vote-type' => [
        'helpful' => 'مفيد',
        'not-helpful' => 'غير مفيد',
    ],

    'conflicts' => [
        'stale_revision' => 'تغيّر هذا التقييم. أعد تحميله قبل المحاولة مرة أخرى.',
        'invalid_transition' => 'هذا الإجراء غير متاح لحالة التقييم الحالية.',
        'media_processing' => 'انتظر اكتمال معالجة الصور ثم أعد تحميل التقييم.',
        'platform_hold' => 'أخفت المنصة هذا التقييم حاليًا.',
    ],

    'errors' => [
        'not-found' => 'التقييم غير موجود.',
        'verified-purchase-required' => 'يمكنك تقييم هذا المنتج بعد استلامه ضمن أحد طلباتك.',
        'order-item-not-delivered' => 'المنتج المحدد لا يظهر ضمن الطلبات التي استلمتها.',
        'already-reviewed' => 'سبق أن قيّمت هذا المنتج.',
        'not-vendor-product' => 'هذا التقييم يخص منتجًا من بائع آخر.',
        'already-replied' => 'تم بالفعل نشر رد البائع على هذا التقييم.',
        'invalid-image' => 'الملف المرفوع ليس صورة صالحة.',
        'too-many-images' => 'يجب ألا يحتوي التقييم على أكثر من :max صور.',
    ],

    'notifications' => [
        'review-request-title' => 'كيف كان طلبك؟',
        'review-request-message' => 'عدد المنتجات التي يمكنك تقييمها: :count. المنتجات: :products. شاركنا رأيك.',
        'submitted-title' => 'تقييم بانتظار المراجعة',
        'submitted-message' => 'تقييم جديد على المنتج رقم #:product_id يحتاج إلى مراجعة.',
        'approved-title' => 'تمت الموافقة على تقييمك',
        'approved-message' => 'يظهر تقييمك الآن على واجهة المتجر.',
        'rejected-title' => 'لم تتم الموافقة على تقييمك',
        'rejected-message' => 'تم رفض تقييمك: :reason',
        'rejected-default-reason' => 'لا يلتزم بإرشادات التقييم لدينا',
        'reply-title' => 'وصلك رد على تقييمك',
        'reply-message' => 'ردّ التاجر على تقييمك.',
    ],

    'acl' => [
        'reviews' => [
            'reviews' => 'التقييمات',
            'show' => 'عرض التقييمات',
            'takedown' => 'إزالة التقييمات',
        ],
    ],

    'tenant-acl' => [
        'reviews' => [
            'reviews' => 'التقييمات',
            'show' => 'عرض التقييمات',
            'approve' => 'الموافقة على التقييمات',
            'reject' => 'رفض التقييمات',
            'respond' => 'الرد على التقييمات',
            'export' => 'تصدير التقييمات',
            'settings-manage' => 'إدارة إعدادات التقييم',
        ],
    ],

    'vendor-acl' => [
        'reviews' => [
            'reviews' => 'التقييمات',
            'show' => 'عرض التقييمات',
            'respond' => 'الرد على التقييمات',
        ],
    ],

];
