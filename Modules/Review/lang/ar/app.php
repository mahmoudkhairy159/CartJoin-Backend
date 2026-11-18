<?php

declare(strict_types=1);

return [

    'reviews' => [
        'list-retrieved' => 'تم استرجاع التقييمات.',
        'retrieved' => 'تم استرجاع التقييم.',
        'submitted' => 'تم إرسال التقييم.',
        'updated' => 'تم تحديث التقييم.',
        'deleted' => 'تم حذف التقييم.',
        'voted' => 'تم تسجيل التصويت.',
        'image-uploaded' => 'تم رفع الصورة.',
        'approved' => 'تمت الموافقة على التقييم.',
        'rejected' => 'تم رفض التقييم.',
        'responded' => 'تم نشر الرد.',
        'taken-down' => 'تمت إزالة التقييم.',
        'summary-retrieved' => 'تم استرجاع ملخص التقييم.',
        'settings-retrieved' => 'تم استرجاع إعدادات التقييم.',
    ],

    'questions' => [
        'list-retrieved' => 'تم استرجاع الأسئلة.',
        'retrieved' => 'تم استرجاع السؤال.',
        'asked' => 'تم طرح السؤال.',
        'published' => 'تم نشر السؤال.',
        'answered' => 'تم الإجابة على السؤال.',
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

    'errors' => [
        'not-found' => 'التقييم غير موجود.',
        'verified-purchase-required' => 'يلزم وجود سطر طلب تم تسليمه لتقييم هذا المنتج.',
        'order-item-not-delivered' => 'سطر الطلب هذا لا ينتمي إلى طلب تم تسليمه تملكه لهذا المنتج.',
        'already-reviewed' => 'لقد قمت بتقييم هذا المنتج من قبل.',
        'not-vendor-product' => 'هذا التقييم ليس على أحد منتجاتك.',
        'already-replied' => 'تم بالفعل نشر رد البائع على هذا التقييم.',
        'invalid-image' => 'الملف المرفوع ليس صورة صالحة.',
        'too-many-images' => 'يجب ألا يحتوي التقييم على أكثر من :max صور.',
    ],

    'notifications' => [
        'review-request-title' => 'كيف كان طلبك؟',
        'review-request-message' => 'لديك :count منتج(ات) للتقييم: :products. شاركنا رأيك!',
        'submitted-title' => 'تقييم بانتظار المراجعة',
        'submitted-message' => 'تقييم جديد على المنتج رقم #:product_id يحتاج إلى مراجعة.',
        'approved-title' => 'تمت الموافقة على تقييمك',
        'approved-message' => 'أصبح تقييمك الآن مرئيًا في المتجر.',
        'rejected-title' => 'لم تتم الموافقة على تقييمك',
        'rejected-message' => 'تم رفض تقييمك: :reason',
        'rejected-default-reason' => 'لا يلتزم بإرشادات التقييم لدينا',
        'reply-title' => 'شخص ما رد على تقييمك',
        'reply-message' => 'قام التاجر بالرد على تقييمك.',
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
