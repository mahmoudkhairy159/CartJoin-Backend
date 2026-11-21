<?php

declare(strict_types=1);

return [
    'wallet-settlement-retry-note' => 'تم طلب إعادة محاولة تسوية المحفظة. السبب: :reason',
    'wallet-settlement-retry-queued' => 'تمت جدولة إعادة محاولة تسوية المحفظة.',
    'physical-proof-required' => 'أكّد تسليم الشحنة لشركة الشحن أو استلامها من منطقة التجهيز. يتطلب إكمال الطلب اعتماد الكميات وتسجيل إثبات التسليم الفعلي.',
    'review-notice-title' => 'تحتاج تسوية الطلب إلى مراجعة',
    'review-notice-message' => 'تم تحصيل قيمة الطلب :number. افتح الطلب وراجع المخزون ومصادر الدفع قبل تجهيزه.',
    'already-dispatched' => 'تم تسليم الشحنة لشركة الشحن بالفعل. استخدم إجراءات الإرجاع.',
    'refund-authority' => 'يمكن للمسؤولين المخولين فقط اتخاذ قرارات الاسترداد.',
    'refund-incomplete' => 'يجب استرداد كامل قيمة الطلب قبل إغلاق الاسترداد.',
    'settlement-review' => 'راجع تسوية الدفع قبل تجهيز الطلب.',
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
        'list-retrieved' => 'تم جلب الطلبات.',
        'retrieved' => 'تم جلب الطلب.',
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
        'pending' => 'قيد الانتظار',
        'confirmed' => 'مؤكد',
        'processing' => 'قيد التجهيز',
        'shipped' => 'تم الشحن',
        'delivered' => 'تم التوصيل',
        'cancelled' => 'ملغى',
        'refund-requested' => 'طلب استرداد',
        'refunded' => 'تم استرداد المبلغ',
    ],

    'payment-status' => [
        'pending' => 'قيد الانتظار',
        'awaiting-confirmation' => 'بانتظار التأكيد',
        'pending-approval' => 'بانتظار الموافقة',
        'paid' => 'مدفوع',
        'failed' => 'فشل',
        'refunded' => 'تم استرداد المبلغ',
        'partial-refund' => 'استرداد جزئي',
        'expired' => 'منتهي',
    ],

    'shipping-status' => [
        'pending' => 'قيد الانتظار',
        'processing' => 'قيد التجهيز',
        'shipped' => 'تم الشحن',
        'delivered' => 'تم التوصيل',
        'returned' => 'مرتجع',
    ],

    'errors' => [
        'not-found' => 'الطلب غير موجود.',
        'invalid-status-transition' => 'لا يمكن تغيير الطلب إلى الحالة المحددة.',
        'cancellation-restricted' => 'يمكن لمسؤول المتجر فقط إلغاء الطلب في هذه الحالة.',
    ],

    'notes' => [
        'internal' => 'ملاحظة داخلية.',
        'external' => 'ملاحظة عامة.',
    ],
];
