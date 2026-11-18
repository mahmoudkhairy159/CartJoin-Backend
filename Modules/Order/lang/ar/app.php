<?php

declare(strict_types=1);

return [
    'physical-proof-required' => 'أكد التسليم للناقل أو الاستلام من مساحة التعبئة. تتطلب حالة الطلب الكاملة كميات معتمدة وأدلة فعلية محفوظة.',
    'review-notice-title' => 'تحتاج تسوية الطلب إلى مراجعة',
    'review-notice-message' => 'تم تحصيل دفعة الطلب :number. افتح الطلب وراجع المخزون ومصادر الدفع قبل التنفيذ.',
    'already-dispatched' => 'تم إرسال الشحنة بالفعل. استخدم إجراءات الإرجاع.',
    'refund-authority' => 'يمكن للمسؤولين المخولين فقط اتخاذ قرارات الاسترداد.',
    'refund-incomplete' => 'يجب استرداد كامل قيمة الطلب قبل إغلاق الاسترداد.',
    'settlement-review' => 'تتطلب تسوية الدفع مراجعة قبل تنفيذ الطلب.',
    'dispatch-blocked' => 'لا يمكن شحن الطلب في حالته الحالية.',
    'stock-unavailable' => 'المخزون غير كافٍ لشحن الطلب.',

    'vendor-acl' => [
        'orders' => [
            'label' => 'طلبات البائع',
            'orders' => 'طلبات البائع',
            'show' => 'عرض طلبات البائع',
            'update-status' => 'تحديث حالة طلب البائع',
        ],
    ],

    'orders' => [
        'list-retrieved' => 'تم استرجاع الطلبات.',
        'retrieved' => 'تم استرجاع الطلب.',
        'status-updated' => 'تم تحديث حالة الطلب.',
        'note-added' => 'تمت إضافة ملاحظة إلى الطلب.',
        'confirmed' => 'تم تأكيد الطلب.',
        'failed' => 'فشل الطلب.',
        'cancelled' => 'تم إلغاء الطلب.',
        'export-started' => 'بدأ تصدير الطلبات.',
    ],

    // Checkout messages moved to `invoice::app.checkout` — Modules/Invoice
    // owns the checkout flow (one checkout = one umbrella invoice).

    'order-status' => [
        'pending' => 'معلق',
        'confirmed' => 'مؤكد',
        'processing' => 'قيد المعالجة',
        'shipped' => 'تم الشحن',
        'delivered' => 'تم التوصيل',
        'cancelled' => 'ملغى',
        'refund-requested' => 'طلب استرداد',
        'refunded' => 'مسترد',
    ],

    'payment-status' => [
        'pending' => 'معلق',
        'awaiting-confirmation' => 'بانتظار التأكيد',
        'pending-approval' => 'بانتظار الموافقة',
        'paid' => 'مدفوع',
        'failed' => 'فشل',
        'refunded' => 'مسترد',
        'partial-refund' => 'استرداد جزئي',
    ],

    'shipping-status' => [
        'pending' => 'معلق',
        'processing' => 'قيد المعالجة',
        'shipped' => 'تم الشحن',
        'delivered' => 'تم التوصيل',
        'returned' => 'مرتجع',
    ],

    'errors' => [
        'not-found' => 'الطلب غير موجود.',
        'invalid-status-transition' => 'انتقال حالة الطلب غير صالح.',
        'cancellation-restricted' => 'يمكن لمدير المتجر فقط إلغاء الطلب في هذه الحالة.',
    ],

    'notes' => [
        'internal' => 'ملاحظة داخلية.',
        'external' => 'ملاحظة عامة.',
    ],
];
